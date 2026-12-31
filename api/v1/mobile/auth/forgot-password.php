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

check_mobile_rate_limit('forgot_password', 5, 60);

$input = $_POST;
if (empty($input)) {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?: [];
}

$identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? ''));
if ($identifier === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please enter your registered email address or phone number.',
    ]);
    exit;
}

// Per-identifier throttle (max 3 requests per 5 minutes)
$cache = app(\GemData\Classes\SimpleCache::class);
$idRateKey = 'rate_limit:mobile:forgot_id:' . sha1(strtolower($identifier));
$idAttempts = (int) $cache->get($idRateKey, 0);
if ($idAttempts >= 3) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many reset requests for this account. Please wait a few minutes and try again.',
    ]);
    exit;
}
$cache->put($idRateKey, $idAttempts + 1, 300);

$service = app(\GemData\Classes\UserSecurityService::class);
$mailService = app(\GemData\Classes\MailService::class);

$otpData = $service->requestMobilePasswordResetOtp($identifier, client_ip());
if ($otpData) {
    $mailService->sendPasswordResetOtp(
        (string) $otpData['email'],
        (string) $otpData['otp'],
        (int) $otpData['ttl_minutes'],
        [
            'source' => 'mobile_app',
            'reset_id' => (int) $otpData['id'],
        ]
    );
}

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'If an active account matches that email or phone number, a 6-digit verification code has been sent to the registered email.',
]);
