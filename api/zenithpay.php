<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    if (!headers_sent()) {
        header('Allow: POST');
    }
    app(\GemData\Classes\Response::class)->json('error', 'Method not allowed.', [], [], [], 405);
}

$allowedIpsRaw = trim((string) config('payments.zenithpay_webhook_allowed_ips', '195.110.59.12'));
$allowedIps = array_values(array_filter(array_map('trim', explode(',', $allowedIpsRaw))));
$remoteIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$clientIp = client_ip();
if ($allowedIps !== [] && !in_array($remoteIp, $allowedIps, true) && !in_array($clientIp, $allowedIps, true)) {
    app_logger()->warning('ZenithPay webhook rejected because source IP is not allowed.', [
        'remote_ip' => $remoteIp,
        'client_ip' => $clientIp,
    ]);
    app(\GemData\Classes\Response::class)->json('error', 'Webhook source is not allowed.', [], [], [], 403);
}

$payload = $GLOBALS['__mock_php_input'] ?? (file_get_contents('php://input') ?: '');
if ($payload === '' || strlen($payload) > 1048576) {
    app(\GemData\Classes\Response::class)->json('error', 'Invalid webhook payload size.', [], [], [], 400);
}

$decoded = json_decode($payload, true);
if (!is_array($decoded)) {
    app(\GemData\Classes\Response::class)->json('error', 'Invalid JSON payload.', [], [], [], 422);
}

$redactArray = static function (array $value) use (&$redactArray): array {
    $redacted = [];
    foreach ($value as $key => $item) {
        if (preg_match('/authorization|secret|api.?key|token|signature|bvn|nin|email|phone|account.?number/i', (string) $key)) {
            $redacted[$key] = '[redacted]';
            continue;
        }
        $redacted[$key] = is_array($item) ? $redactArray($item) : $item;
    }
    return $redacted;
};

$mask = static function (string $value, int $left = 3, int $right = 3): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (strlen($value) <= $left + $right) {
        return str_repeat('*', strlen($value));
    }
    return substr($value, 0, $left) . '****' . substr($value, -$right);
};

$transactionId = trim((string) ($decoded['transaction_id'] ?? $decoded['orderId'] ?? ''));
if ($transactionId === '') {
    app(\GemData\Classes\Response::class)->json('error', 'Missing transaction ID.', [], [], [], 400);
}

$details = is_array($decoded['paymentDetails'] ?? null) ? $decoded['paymentDetails'] : [];
$status = strtolower(trim((string) ($decoded['status'] ?? '')));
$accountReference = trim((string) ($details['accountReference'] ?? $decoded['accountReference'] ?? ''));
$accountNumber = trim((string) ($details['account_number'] ?? $decoded['accountNumber'] ?? ''));
$grossAmount = round((float) ($details['amountPaid'] ?? $decoded['amountPaid'] ?? 0), 2);
$settlementAmount = round((float) ($details['settlementAmount'] ?? $decoded['settlementAmount'] ?? 0), 2);
$sessionId = trim((string) ($decoded['sessionId'] ?? ''));
$eventKey = 'zenithpay:' . $transactionId;
$idempotencyKey = strlen('zenithpay-funding:' . $transactionId) <= 120
    ? 'zenithpay-funding:' . $transactionId
    : 'zenithpay-funding:' . hash('sha256', $transactionId);
$safePayload = $redactArray($decoded);

$db = db();
$webhookEventId = null;

try {
    $existingEvent = $db->first(
        'SELECT id, processing_status FROM webhook_events WHERE source = :source AND event_key = :event_key LIMIT 1',
        ['source' => 'zenithpay', 'event_key' => $eventKey]
    );
    if ($existingEvent) {
        app(\GemData\Classes\Response::class)->json('success', 'Duplicate webhook ignored.', [
            'event_key' => $eventKey,
            'processing_status' => $existingEvent['processing_status'],
        ]);
    }

    $db->beginTransaction();

    $db->execute(
        'INSERT INTO webhook_events (source, event_key, signature, payload_json, processing_status)
         VALUES (:source, :event_key, :signature, :payload_json, :processing_status)',
        [
            'source' => 'zenithpay',
            'event_key' => $eventKey,
            'signature' => hash('sha256', $payload),
            'payload_json' => json_encode($safePayload),
            'processing_status' => 'pending',
        ]
    );
    $webhookEventId = $db->lastInsertId();

    if ($status !== 'success' || $grossAmount <= 0 || ($accountReference === '' && $accountNumber === '')) {
        $db->execute(
            'UPDATE webhook_events SET processing_status = :status, processed_at = NOW() WHERE id = :id',
            ['status' => 'processed', 'id' => $webhookEventId]
        );
        $db->commit();

        app(\GemData\Classes\Response::class)->json('success', 'ZenithPay webhook received without wallet credit.', [
            'event_key' => $eventKey,
            'credited' => false,
        ]);
    }

    $fundingAccount = $db->first(
        'SELECT * FROM user_funding_accounts
         WHERE provider = :provider
           AND ((account_reference = :account_reference AND :ref_check <> "")
                OR (dedicated_account_number = :account_number AND :num_check <> ""))
         LIMIT 1 FOR UPDATE',
        [
            'provider' => 'zenithpay',
            'account_reference' => $accountReference,
            'ref_check' => $accountReference,
            'account_number' => $accountNumber,
            'num_check' => $accountNumber,
        ]
    );

    if (!$fundingAccount || ($fundingAccount['status'] ?? '') !== 'assigned') {
        $db->execute(
            'UPDATE webhook_events SET processing_status = :status, processed_at = NOW() WHERE id = :id',
            ['status' => 'failed', 'id' => $webhookEventId]
        );
        $db->commit();

        app_logger()->warning('ZenithPay webhook could not be matched to an assigned funding account.', [
            'event_key' => $eventKey,
            'account_hint' => $mask($accountNumber),
        ]);

        app(\GemData\Classes\Response::class)->json('success', 'ZenithPay webhook logged for account review.', [
            'event_key' => $eventKey,
            'credited' => false,
        ]);
    }

    $fundingRequest = $db->first(
        'SELECT * FROM wallet_funding_requests
         WHERE user_id = :user_id AND idempotency_key = :idempotency_key
         LIMIT 1 FOR UPDATE',
        [
            'user_id' => (int) $fundingAccount['user_id'],
            'idempotency_key' => $idempotencyKey,
        ]
    );

    if (!$fundingRequest) {
        $requestReference = 'ZFW' . strtoupper(bin2hex(random_bytes(5)));
        $db->execute(
            'INSERT INTO wallet_funding_requests
                (user_id, reference, provider, provider_reference, amount, currency, status, callback_token_hash, idempotency_key, verified_at, meta_json)
             VALUES
                (:user_id, :reference, :provider, :provider_reference, :amount, :currency, :status, :callback_token_hash, :idempotency_key, NOW(), :meta_json)',
            [
                'user_id' => (int) $fundingAccount['user_id'],
                'reference' => $requestReference,
                'provider' => 'zenithpay',
                'provider_reference' => $transactionId,
                'amount' => $grossAmount,
                'currency' => 'NGN',
                'status' => 'initiated',
                'callback_token_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                'idempotency_key' => $idempotencyKey,
                'meta_json' => json_encode([
                    'provider' => 'zenithpay',
                    'event_key' => $eventKey,
                    'session_id' => $sessionId !== '' ? $sessionId : null,
                    'settlement_amount' => $settlementAmount > 0 ? $settlementAmount : null,
                    'account_hint' => $mask($accountNumber),
                ]),
            ]
        );
        $fundingRequest = $db->first(
            'SELECT * FROM wallet_funding_requests WHERE reference = :reference LIMIT 1 FOR UPDATE',
            ['reference' => $requestReference]
        );
    }

    if (!$fundingRequest) {
        throw new RuntimeException('ZenithPay funding request could not be loaded.');
    }

    if (($fundingRequest['status'] ?? '') === 'credited') {
        $db->execute(
            'UPDATE webhook_events SET processing_status = :status, processed_at = NOW() WHERE id = :id',
            ['status' => 'processed', 'id' => $webhookEventId]
        );
        $db->commit();

        app(\GemData\Classes\Response::class)->json('success', 'Duplicate ZenithPay funding webhook ignored.', [
            'event_key' => $eventKey,
            'credited' => false,
        ]);
    }

    $db->execute(
        'UPDATE wallet_funding_requests
         SET provider_reference = :provider_reference, amount = :amount, currency = :currency, status = :status, verified_at = NOW(), credited_at = NOW()
         WHERE id = :id',
        [
            'provider_reference' => $transactionId,
            'amount' => $grossAmount,
            'currency' => 'NGN',
            'status' => 'credited',
            'id' => (int) $fundingRequest['id'],
        ]
    );

    app(\GemData\Classes\Wallet::class)->credit(
        (int) $fundingAccount['user_id'],
        $grossAmount,
        'Wallet funding confirmed via ZenithPay transfer',
        'system',
        [
            'provider' => 'zenithpay',
            'funding_reference' => (string) $fundingRequest['reference'],
            'provider_reference' => $transactionId,
            'event_key' => $eventKey,
        ],
        'funding',
        (int) $fundingRequest['id'],
        $idempotencyKey,
        'zenithpay'
    );

    app(\GemData\Classes\NotificationService::class)->create(
        (int) $fundingAccount['user_id'],
        'Wallet funded',
        sprintf('Your wallet has been credited with %s via ZenithPay.', money($grossAmount)),
        'success'
    );

    $db->execute(
        'UPDATE webhook_events SET processing_status = :status, processed_at = NOW() WHERE id = :id',
        ['status' => 'processed', 'id' => $webhookEventId]
    );

    $db->commit();

    app(\GemData\Classes\Response::class)->json('success', 'Wallet credited.', [
        'event_key' => $eventKey,
        'credited' => true,
        'amount' => $grossAmount,
    ]);
} catch (Throwable $throwable) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if ($webhookEventId !== null) {
        try {
            $db->execute(
                'UPDATE webhook_events SET processing_status = :status, processed_at = NOW() WHERE id = :id',
                ['status' => 'failed', 'id' => $webhookEventId]
            );
        } catch (Throwable) {
        }
    }
    app_logger()->error('ZenithPay webhook processing failed.', [
        'event_key' => $eventKey,
        'error' => $throwable->getMessage(),
    ]);
    app(\GemData\Classes\Response::class)->json('error', 'Webhook processing failed.', [], [], [], 500);
}
