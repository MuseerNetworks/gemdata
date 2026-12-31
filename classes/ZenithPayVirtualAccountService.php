<?php

declare(strict_types=1);

namespace GemData\Classes;

use RuntimeException;

class ZenithPayVirtualAccountService
{
    private const PROVIDER = 'zenithpay';

    public function __construct(
        private Database $db,
        private ActivityLogger $logger,
        private NotificationService $notifications
    ) {
    }

    public function isConfigured(): bool
    {
        return (bool) config('payments.zenithpay_enabled', false)
            && trim((string) config('payments.zenithpay_bearer_token', '')) !== ''
            && trim((string) config('payments.zenithpay_assign_url', 'https://zenithpay.ng/api/dedicated_account/assign')) !== '';
    }

    public function getForUser(int $userId): ?array
    {
        return $this->db->first(
            'SELECT * FROM user_funding_accounts WHERE user_id = :user_id AND provider = :provider LIMIT 1',
            ['user_id' => $userId, 'provider' => self::PROVIDER]
        );
    }

    public function ensureAccountForUser(int $userId, bool $forceRetry = false, ?int $adminId = null, ?string $bvn = null): array
    {
        $user = $this->db->first('SELECT * FROM users WHERE id = :id LIMIT 1', ['id' => $userId]);
        if (!$user) {
            throw new RuntimeException('User was not found for ZenithPay account generation.');
        }

        $existing = $this->getForUser($userId);
        if ($existing && ($existing['status'] ?? '') === 'assigned' && !$forceRetry) {
            return $existing;
        }

        if (!$this->isConfigured()) {
            $failed = $this->upsertAccountRow($userId, [
                'status' => 'failed',
                'last_error_message' => 'ZenithPay funding account is not configured yet.',
                'requested_at' => date('Y-m-d H:i:s'),
            ]);
            $this->logFailure($userId, 'ZenithPay funding account is not configured yet.', $adminId);
            return $failed;
        }

        if (!function_exists('curl_init')) {
            $failed = $this->upsertAccountRow($userId, [
                'status' => 'failed',
                'last_error_message' => 'PHP cURL extension is required for ZenithPay integration.',
                'requested_at' => date('Y-m-d H:i:s'),
            ]);
            $this->logFailure($userId, 'PHP cURL extension is required for ZenithPay integration.', $adminId);
            return $failed;
        }

        $cleanBvn = preg_replace('/\D/', '', (string) $bvn) ?? '';
        if (!preg_match('/^\d{11}$/', $cleanBvn)) {
            throw new RuntimeException('Enter a valid 11-digit BVN to generate your ZenithPay virtual account.');
        }

        [$firstName, $lastName] = $this->splitFullName((string) ($user['full_name'] ?? 'GemData User'));
        $accountName = trim($firstName . ' ' . $lastName);

        $this->upsertAccountRow($userId, [
            'status' => 'pending',
            'last_error_message' => null,
            'requested_at' => date('Y-m-d H:i:s'),
        ]);

        try {
            $response = $this->assignDedicatedAccount(
                $cleanBvn,
                $accountName,
                $firstName,
                $lastName,
                (string) ($user['email'] ?? '')
            );
        } catch (RuntimeException $exception) {
            $failed = $this->upsertAccountRow($userId, [
                'status' => 'failed',
                'last_error_message' => $exception->getMessage(),
                'requested_at' => date('Y-m-d H:i:s'),
            ]);
            $this->logFailure($userId, $exception->getMessage(), $adminId);
            return $failed;
        }

        $accountNumber = trim((string) ($response['accountNumber'] ?? $response['account_number'] ?? ''));
        $accountReference = trim((string) ($response['accountReference'] ?? $response['account_reference'] ?? ''));
        $resolvedName = trim((string) ($response['accountName'] ?? $response['account_name'] ?? $accountName));
        $bankName = trim((string) ($response['bankName'] ?? $response['bank_name'] ?? 'Zenith Bank'));

        if ($accountNumber === '' || $accountReference === '') {
            $message = 'ZenithPay did not return an account reference and number.';
            $failed = $this->upsertAccountRow($userId, [
                'status' => 'failed',
                'last_error_message' => $message,
                'requested_at' => date('Y-m-d H:i:s'),
                'meta_json' => json_encode($this->redactResponse($response)),
            ]);
            $this->logFailure($userId, $message, $adminId);
            return $failed;
        }

        $stored = $this->upsertAccountRow($userId, [
            'account_reference' => $accountReference,
            'dedicated_account_number' => $accountNumber,
            'account_name' => $resolvedName,
            'bank_name' => $bankName,
            'bank_slug' => $this->slug($bankName),
            'status' => 'assigned',
            'last_error_message' => null,
            'requested_at' => date('Y-m-d H:i:s'),
            'assigned_at' => date('Y-m-d H:i:s'),
            'meta_json' => json_encode([
                'response_code' => $response['response_code'] ?? null,
                'accountReference' => $accountReference,
                'accountName' => $resolvedName,
                'bankName' => $bankName,
                'accountStatus' => $response['accountStatus'] ?? null,
                'createdOn' => $response['createdOn'] ?? null,
            ]),
        ]);

        $this->logger->log($adminId !== null ? 'admin' : 'user', $adminId ?? $userId, 'zenithpay_account_assigned', 'ZenithPay funding account assigned.', [
            'user_id' => $userId,
            'bank_name' => $stored['bank_name'] ?? null,
        ]);

        if (($existing['status'] ?? '') !== 'assigned') {
            $this->notifications->create($userId, 'Funding account ready', 'Your ZenithPay funding account is ready for wallet funding.', 'success');
        }

        return $stored;
    }

    private function assignDedicatedAccount(string $bvn, string $accountName, string $firstName, string $lastName, string $email): array
    {
        $token = trim((string) config('payments.zenithpay_bearer_token', ''));
        $url = trim((string) config('payments.zenithpay_assign_url', 'https://zenithpay.ng/api/dedicated_account/assign'));
        if ($token === '' || $url === '') {
            throw new RuntimeException('ZenithPay API credentials are not configured.');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'bvn' => $bvn,
                'account_name' => $accountName,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Accept: application/json',
                'Content-Type: application/x-www-form-urlencoded',
            ],
        ]);

        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('ZenithPay request failed: ' . ($error ?: 'network error'));
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('ZenithPay returned an invalid response.');
        }

        if ($statusCode < 200 || $statusCode >= 300 || empty($decoded['status'])) {
            throw new RuntimeException((string) ($decoded['message'] ?? $decoded['error'] ?? 'ZenithPay could not create the account.'));
        }

        return $decoded;
    }

    private function splitFullName(string $fullName): array
    {
        $clean = preg_replace('/\s+/', ' ', trim($fullName)) ?? '';
        $parts = $clean !== '' ? explode(' ', $clean, 2) : ['GemData', 'User'];
        $first = trim($parts[0] ?? 'GemData') ?: 'GemData';
        $last = trim($parts[1] ?? $first) ?: $first;
        return [$first, $last];
    }

    private function upsertAccountRow(int $userId, array $fields): array
    {
        $allowed = [
            'provider',
            'account_reference',
            'dedicated_account_id',
            'dedicated_account_number',
            'account_name',
            'bank_name',
            'bank_slug',
            'status',
            'last_error_message',
            'requested_at',
            'assigned_at',
            'meta_json',
        ];

        $payload = array_intersect_key($fields, array_flip($allowed));
        $payload['user_id'] = $userId;
        $payload['provider'] = self::PROVIDER;

        $columns = array_keys($payload);
        $insertSql = implode(', ', $columns);
        $insertVals = implode(', ', array_map(static fn(string $column): string => ':' . $column, $columns));
        $updates = implode(', ', array_map(
            static fn(string $column): string => $column . ' = VALUES(' . $column . ')',
            array_filter($columns, static fn(string $column): bool => $column !== 'user_id')
        ));

        $this->db->execute(
            "INSERT INTO user_funding_accounts ({$insertSql}) VALUES ({$insertVals}) ON DUPLICATE KEY UPDATE {$updates}",
            $payload
        );

        return $this->getForUser($userId) ?? [];
    }

    private function redactResponse(array $response): array
    {
        $redacted = [];
        foreach ($response as $key => $value) {
            if (preg_match('/authorization|secret|api.?key|token|bvn|nin|email|phone|account.?number/i', (string) $key)) {
                $redacted[$key] = '[redacted]';
                continue;
            }
            $redacted[$key] = is_array($value) ? $this->redactResponse($value) : $value;
        }
        return $redacted;
    }

    private function slug(string $value): ?string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $value) ?? '', '-'));
        return $slug !== '' ? $slug : null;
    }

    private function logFailure(int $userId, string $message, ?int $adminId): void
    {
        $this->logger->log($adminId !== null ? 'admin' : 'user', $adminId ?? $userId, 'zenithpay_account_failed', 'ZenithPay funding account generation failed.', [
            'user_id' => $userId,
            'error' => $message,
        ]);
    }
}
