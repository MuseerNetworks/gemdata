<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use POST.',
    ]);
    exit;
}

check_mobile_rate_limit('generate_funding_account', 5, 60);
$user = require_mobile_user();

$input = $_POST;
if (empty($input)) {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?: [];
}

$bvn = trim((string) ($input['bvn'] ?? ''));

try {
    $fundingAccounts = app(\GemData\Classes\FundingAccountProviderService::class);
    $existing = $fundingAccounts->getActiveAccountForUser((int) $user['id']);
    $account = $fundingAccounts->ensureActiveAccountForUser(
        (int) $user['id'],
        !$existing || ($existing['status'] ?? '') !== 'assigned',
        null,
        $bvn !== '' ? $bvn : null
    );

    if (($account['status'] ?? '') !== 'assigned' || trim((string) ($account['dedicated_account_number'] ?? '')) === '') {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => (string) (($account['last_error_message'] ?? '') ?: 'Could not generate funding account. Please try again.'),
        ]);
        exit;
    }

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Your funding account is ready.',
        'data' => [
            'account' => [
                'bank_name' => (string) ($account['bank_name'] ?? ''),
                'account_number' => (string) ($account['dedicated_account_number'] ?? ''),
                'account_name' => (string) ($account['account_name'] ?? ''),
                'provider' => (string) ($account['provider'] ?? ''),
            ],
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage() ?: 'Could not generate funding account.',
    ]);
}
