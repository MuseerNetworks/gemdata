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

check_mobile_rate_limit('reset_password', 5, 60);

$input = $_POST;
if (empty($input)) {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?: [];
}

$resetId = (int) ($input['reset_id'] ?? 0);
$resetToken = trim((string) ($input['reset_token'] ?? ''));
$newPassword = (string) ($input['new_password'] ?? '');
$confirmPassword = (string) ($input['confirm_password'] ?? '');

if ($resetId < 1 || $resetToken === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Reset session is missing or invalid. Please request a new code.',
    ]);
    exit;
}

if ($newPassword === '' || $confirmPassword === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please enter and confirm your new password.',
    ]);
    exit;
}

if (!hash_equals($newPassword, $confirmPassword)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'New password and confirmation do not match.',
    ]);
    exit;
}

try {
    $service = app(\GemData\Classes\UserSecurityService::class);
    $service->completeMobilePasswordReset($resetId, $resetToken, $newPassword, client_ip());
    if (user()) {
        auth()->logoutUser();
    }

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Your password has been reset and all active sessions have been signed out. Please log in with your new password.',
    ]);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
}
