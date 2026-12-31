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

check_mobile_rate_limit('verify_reset_otp', 10, 60);

$input = $_POST;
if (empty($input)) {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?: [];
}

$identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? ''));
$otp = trim((string) ($input['otp'] ?? ''));

if ($identifier === '' || $otp === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Account identifier and 6-digit verification code are required.',
    ]);
    exit;
}

$service = app(\GemData\Classes\UserSecurityService::class);
$verified = $service->verifyMobilePasswordResetOtp($identifier, $otp, client_ip());

if (!$verified) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid or expired verification code. Please check the code and try again.',
    ]);
    exit;
}

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Code verified. You can now set a new password.',
    'data' => [
        'reset_id' => (int) $verified['reset_id'],
        'reset_token' => (string) $verified['reset_token'],
    ],
]);
