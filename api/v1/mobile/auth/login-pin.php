<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

check_mobile_rate_limit('login_pin', 10, 60);

$input = $_POST;
if (empty($input)) {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?: [];
}

$email = strtolower(trim((string) ($input['email'] ?? '')));
$pin = preg_replace('/\D+/', '', (string) ($input['login_pin'] ?? '')) ?? '';

if ($email === '' || !preg_match('/^\d{6}$/', $pin)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Email and 6-digit passcode are required.']);
    exit;
}

$db = db();
$user = $db->first('SELECT * FROM users WHERE email = :email LIMIT 1', ['email' => $email]);
if (!$user || ($user['status'] ?? 'inactive') !== 'active') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Invalid passcode or account unavailable.']);
    exit;
}

if (!empty($user['security_lock_until']) && strtotime((string) $user['security_lock_until']) > time()) {
    http_response_code(423);
    echo json_encode([
        'success' => false,
        'requires_password' => true,
        'message' => 'Account temporarily locked. Please sign in with your password.',
    ]);
    exit;
}

if (empty($user['login_pin_hash'])) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'requires_password' => true,
        'message' => 'Passcode sign-in is not set up. Please sign in with your password.',
    ]);
    exit;
}

if (!empty($user['login_pin_locked_until']) && strtotime((string) $user['login_pin_locked_until']) > time()) {
    http_response_code(423);
    echo json_encode([
        'success' => false,
        'requires_password' => true,
        'message' => 'Too many incorrect passcode attempts. Please sign in with your password.',
    ]);
    exit;
}

$logger = app(\GemData\Classes\ActivityLogger::class);

if (!password_verify($pin, (string) $user['login_pin_hash'])) {
    $attempts = ((int) ($user['login_pin_attempts'] ?? 0)) + 1;
    if ($attempts >= 5) {
        $db->execute(
            'UPDATE users SET login_pin_attempts = :attempts, login_pin_locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = :id',
            ['attempts' => $attempts, 'id' => (int) $user['id']]
        );
        $logger->log('user', (int) $user['id'], 'mobile_login_pin_locked', '6-digit login passcode locked after 5 failed attempts.');
        http_response_code(423);
        echo json_encode([
            'success' => false,
            'requires_password' => true,
            'message' => 'Too many incorrect passcode attempts. Please sign in with your password.',
        ]);
        exit;
    }

    $db->execute(
        'UPDATE users SET login_pin_attempts = :attempts WHERE id = :id',
        ['attempts' => $attempts, 'id' => (int) $user['id']]
    );
    $logger->log('user', (int) $user['id'], 'mobile_login_pin_failed', 'Incorrect 6-digit mobile login passcode.', ['attempts' => $attempts]);
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Incorrect passcode. ' . (5 - $attempts) . ' attempt(s) remaining.',
    ]);
    exit;
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['last_activity_at'] = time();

$db->execute(
    'UPDATE users SET last_login_at = NOW(), login_pin_attempts = 0, login_pin_locked_until = NULL WHERE id = :id',
    ['id' => (int) $user['id']]
);

$refreshToken = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $refreshToken);
$deviceId = trim((string) ($input['device_id'] ?? 'unknown_device'));
$expiresAt = date('Y-m-d H:i:s', time() + 30 * 86400);

try {
    $hasMobileTokensTable = (bool) $db->first("SHOW TABLES LIKE 'mobile_device_tokens'");
    if ($hasMobileTokensTable) {
        $db->execute(
            'DELETE FROM mobile_device_tokens WHERE user_id = :user_id AND device_id = :device_id',
            ['user_id' => (int) $user['id'], 'device_id' => $deviceId]
        );
        $db->execute(
            'INSERT INTO mobile_device_tokens (user_id, device_id, token_hash, expires_at)
             VALUES (:user_id, :device_id, :token_hash, :expires_at)',
            [
                'user_id' => (int) $user['id'],
                'device_id' => $deviceId,
                'token_hash' => $tokenHash,
                'expires_at' => $expiresAt,
            ]
        );
    }
} catch (Throwable) {
}

$walletBalance = 0.0;
try {
    $walletRow = $db->safeFirst('SELECT balance FROM wallets WHERE user_id = :id LIMIT 1', ['id' => (int) $user['id']]);
    $walletBalance = (float) ($walletRow['balance'] ?? $user['balance'] ?? 0);
} catch (Throwable) {
    $walletBalance = (float) ($user['balance'] ?? 0);
}

$logger->log('user', (int) $user['id'], 'mobile_login_pin_success', 'User signed in with 6-digit mobile passcode.');

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Successfully authenticated.',
    'data' => [
        'refresh_token' => $refreshToken,
        'user' => [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'full_name' => (string) $user['full_name'],
            'balance' => $walletBalance,
            'has_login_pin' => true,
        ],
    ],
]);
