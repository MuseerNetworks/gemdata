<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

check_mobile_rate_limit('delete_account', 5, 60);
$user = require_mobile_user();

$input = $_POST;
if (empty($input)) {
    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody, true) ?: [];
}

$password = (string) ($input['password'] ?? '');
if ($password === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please enter your current password to confirm account deletion.']);
    exit;
}

$db = db();
$userId = (int) $user['id'];
$freshUser = $db->first('SELECT id, password_hash, status FROM users WHERE id = :id LIMIT 1', ['id' => $userId]);
if (!$freshUser || ($freshUser['status'] ?? 'inactive') !== 'active') {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Account not found or already deactivated.']);
    exit;
}

if (!password_verify($password, (string) $freshUser['password_hash'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Incorrect password. Account deletion cancelled.']);
    exit;
}

$walletRow = $db->safeFirst('SELECT balance FROM wallets WHERE user_id = :id LIMIT 1', ['id' => $userId]);
$balance = (float) ($walletRow['balance'] ?? 0.0);
if ($balance > 0.009) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Please use or withdraw your remaining wallet balance (' . money($balance) . ') before deleting your account.',
    ]);
    exit;
}

$deletedEmail = 'deleted_' . $userId . '_' . bin2hex(random_bytes(4)) . '@deleted.gemdata.local';
$deletedPhone = '000' . str_pad((string) $userId, 8, '0', STR_PAD_LEFT);

$db->beginTransaction();
try {
    $db->execute(
        'UPDATE users
         SET full_name = :full_name,
             email = :email,
             phone = :phone,
             password_hash = :password_hash,
             transaction_pin_hash = NULL,
             login_pin_hash = NULL,
             login_pin_attempts = 0,
             login_pin_locked_until = NULL,
             status = "inactive"
         WHERE id = :id',
        [
            'full_name' => 'Deleted User',
            'email' => $deletedEmail,
            'phone' => $deletedPhone,
            'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
            'id' => $userId,
        ]
    );

    if ($db->first("SHOW TABLES LIKE 'mobile_device_tokens'")) {
        $db->execute('DELETE FROM mobile_device_tokens WHERE user_id = :id', ['id' => $userId]);
    }
    if ($db->first("SHOW TABLES LIKE 'user_password_reset_tokens'")) {
        $db->execute('UPDATE user_password_reset_tokens SET used_at = NOW() WHERE user_id = :id AND used_at IS NULL', ['id' => $userId]);
    }
    if ($db->first("SHOW TABLES LIKE 'mobile_password_reset_otps'")) {
        $db->execute('UPDATE mobile_password_reset_otps SET used_at = NOW() WHERE user_id = :id AND used_at IS NULL', ['id' => $userId]);
    }

    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to delete account right now.']);
    exit;
}

app(\GemData\Classes\ActivityLogger::class)->log('user', $userId, 'user_account_deleted', 'User deleted their account from the mobile app.');
auth()->logoutUser();

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Your account has been permanently deleted.',
]);
