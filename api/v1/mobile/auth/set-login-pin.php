<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

check_mobile_rate_limit('set_login_pin', 10, 60);
$user = require_mobile_user();

$input = $_POST;
if (empty($input)) {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?: [];
}

$pin = preg_replace('/\D+/', '', (string) ($input['login_pin'] ?? '')) ?? '';
$confirmPin = preg_replace('/\D+/', '', (string) ($input['confirm_pin'] ?? $pin)) ?? '';

if (!preg_match('/^\d{6}$/', $pin)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Passcode must be exactly 6 digits.']);
    exit;
}

if (!hash_equals($pin, $confirmPin)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Passcodes do not match.']);
    exit;
}

$weakPins = ['000000', '111111', '222222', '333333', '444444', '555555', '666666', '777777', '888888', '999999', '123456', '654321'];
if (in_array($pin, $weakPins, true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Please choose a less predictable 6-digit passcode.']);
    exit;
}

$db = db();
$db->execute(
    'UPDATE users SET login_pin_hash = :hash, login_pin_attempts = 0, login_pin_locked_until = NULL WHERE id = :id',
    ['hash' => password_hash($pin, PASSWORD_DEFAULT), 'id' => (int) $user['id']]
);

app(\GemData\Classes\ActivityLogger::class)->log('user', (int) $user['id'], 'mobile_login_pin_set', 'User configured 6-digit mobile login passcode.');

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => '6-digit login passcode saved.',
]);
