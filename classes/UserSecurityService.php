<?php

declare(strict_types=1);

namespace GemData\Classes;

use RuntimeException;
use Throwable;

class UserSecurityService
{
    public function __construct(
        private Database $db,
        private ActivityLogger $logger
    ) {
    }

    public function createPasswordReset(int $userId, int $adminId): array
    {
        $user = $this->db->first('SELECT id, email FROM users WHERE id = :id LIMIT 1', ['id' => $userId]);
        if (!$user) {
            throw new RuntimeException('User not found.');
        }

        $token = bin2hex(random_bytes(24));
        $tokenHash = password_hash($token, PASSWORD_DEFAULT);

        $this->db->execute(
            'UPDATE user_password_reset_tokens
             SET used_at = NOW()
             WHERE user_id = :user_id AND used_at IS NULL',
            ['user_id' => $userId]
        );

        $this->db->execute(
            'INSERT INTO user_password_reset_tokens (user_id, token_hash, expires_at, created_by_admin_id)
             VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 1 HOUR), :created_by_admin_id)',
            [
                'user_id' => $userId,
                'token_hash' => $tokenHash,
                'created_by_admin_id' => $adminId,
            ]
        );

        $resetId = $this->db->lastInsertId();
        $reset = $this->db->first(
            'SELECT expires_at FROM user_password_reset_tokens WHERE id = :id LIMIT 1',
            ['id' => $resetId]
        );
        $expiresAt = (string) ($reset['expires_at'] ?? '');

        $this->logger->log('admin', $adminId, 'user_password_reset_link_created', 'Created user password reset link.', [
            'user_id' => $userId,
            'reset_id' => $resetId,
        ]);

        return [
            'id' => $resetId,
            'token' => $token,
            'expires_at' => $expiresAt,
            'email' => $user['email'],
        ];
    }

    public function createSelfServicePasswordResetByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        $user = $this->db->first(
            'SELECT id, email, status FROM users WHERE email = :email LIMIT 1',
            ['email' => $email]
        );

        if (!$user || ($user['status'] ?? 'inactive') !== 'active') {
            return null;
        }

        $token = bin2hex(random_bytes(24));
        $tokenHash = password_hash($token, PASSWORD_DEFAULT);

        $this->db->execute(
            'UPDATE user_password_reset_tokens
             SET used_at = NOW()
             WHERE user_id = :user_id AND used_at IS NULL',
            ['user_id' => $user['id']]
        );

        $this->db->execute(
            'INSERT INTO user_password_reset_tokens (user_id, token_hash, expires_at, created_by_admin_id)
             VALUES (:user_id, :token_hash, DATE_ADD(NOW(), INTERVAL 1 HOUR), NULL)',
            [
                'user_id' => $user['id'],
                'token_hash' => $tokenHash,
            ]
        );

        $resetId = $this->db->lastInsertId();
        $reset = $this->db->first(
            'SELECT expires_at FROM user_password_reset_tokens WHERE id = :id LIMIT 1',
            ['id' => $resetId]
        );
        $expiresAt = (string) ($reset['expires_at'] ?? '');

        $this->logger->log('user', (int) $user['id'], 'user_password_reset_requested', 'User requested a self-service password reset link.', [
            'reset_id' => $resetId,
            'email' => $email,
        ]);

        return [
            'id' => $resetId,
            'token' => $token,
            'expires_at' => $expiresAt,
            'email' => $user['email'],
        ];
    }

    public function validatePasswordReset(int $resetId, string $token): ?array
    {
        $reset = $this->db->first(
            'SELECT prt.*, u.email, u.full_name
             FROM user_password_reset_tokens prt
             INNER JOIN users u ON u.id = prt.user_id
             WHERE prt.id = :id AND prt.used_at IS NULL AND prt.expires_at >= NOW()
             LIMIT 1',
            ['id' => $resetId]
        );
        if (!$reset) {
            return null;
        }

        return password_verify($token, $reset['token_hash']) ? $reset : null;
    }

    public function consumePasswordReset(int $resetId, string $token, string $newPassword): void
    {
        $reset = $this->validatePasswordReset($resetId, $token);
        if (!$reset) {
            throw new RuntimeException('This reset link is invalid or expired.');
        }

        $this->db->beginTransaction();
        try {
            $this->db->execute(
                'UPDATE users SET password_hash = :password_hash WHERE id = :id',
                ['password_hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $reset['user_id']]
            );
            $this->db->execute(
                'UPDATE user_password_reset_tokens SET used_at = NOW() WHERE id = :id',
                ['id' => $resetId]
            );
            $this->db->commit();
        } catch (Throwable $throwable) {
            $this->db->rollBack();
            throw $throwable;
        }

        $this->logger->log('user', (int) $reset['user_id'], 'user_password_reset_completed', 'User completed password reset.', [
            'reset_id' => $resetId,
        ]);
    }

    public function findActiveUserByIdentifier(string $identifier): ?array
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return null;
        }

        if (str_contains($trimmed, '@')) {
            $email = strtolower($trimmed);
            $user = $this->db->first(
                'SELECT id, email, phone, full_name, status FROM users WHERE email = :email LIMIT 1',
                ['email' => $email]
            );
            return ($user && ($user['status'] ?? 'inactive') === 'active') ? $user : null;
        }

        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        if (strlen($digits) < 10) {
            return null;
        }
        $candidates = [$trimmed, $digits];
        if (str_starts_with($digits, '234') && strlen($digits) === 13) {
            $candidates[] = '0' . substr($digits, 3);
            $candidates[] = '+' . $digits;
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $candidates[] = '234' . substr($digits, 1);
            $candidates[] = '+234' . substr($digits, 1);
        }
        $candidates = array_values(array_unique($candidates));
        $placeholders = implode(',', array_fill(0, count($candidates), '?'));
        $user = $this->db->first(
            "SELECT id, email, phone, full_name, status FROM users WHERE phone IN ({$placeholders}) LIMIT 1",
            $candidates
        );
        return ($user && ($user['status'] ?? 'inactive') === 'active') ? $user : null;
    }

    public function validatePasswordStrength(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters long.';
        }
        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password must include uppercase, lowercase, and at least one number.';
        }
        return null;
    }

    public function requestMobilePasswordResetOtp(string $identifier, string $ipAddress): ?array
    {
        $normalizedIdentifier = strtolower(trim($identifier));
        $user = $this->findActiveUserByIdentifier($identifier);
        if (!$user) {
            $this->logger->log('user', 0, 'mobile_password_reset_requested_unknown', 'Password reset requested for unknown or inactive account.', [
                'identifier_hash' => hash('sha256', $normalizedIdentifier),
                'ip_address' => $ipAddress,
            ]);
            return null;
        }

        $userId = (int) $user['id'];
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);

        $this->db->execute(
            'UPDATE mobile_password_reset_otps SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL',
            ['user_id' => $userId]
        );

        $this->db->execute(
            'INSERT INTO mobile_password_reset_otps (user_id, identifier, otp_hash, expires_at, ip_address)
             VALUES (:user_id, :identifier, :otp_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE), :ip_address)',
            [
                'user_id' => $userId,
                'identifier' => $normalizedIdentifier,
                'otp_hash' => $otpHash,
                'ip_address' => $ipAddress,
            ]
        );

        $resetId = $this->db->lastInsertId();
        $this->logger->log('user', $userId, 'mobile_password_reset_otp_requested', 'Mobile user requested password reset OTP.', [
            'reset_id' => $resetId,
            'ip_address' => $ipAddress,
        ]);

        return [
            'id' => $resetId,
            'user_id' => $userId,
            'email' => (string) $user['email'],
            'otp' => $otp,
            'ttl_minutes' => 10,
        ];
    }

    public function verifyMobilePasswordResetOtp(string $identifier, string $otp, string $ipAddress): ?array
    {
        $otp = preg_replace('/\D+/', '', $otp) ?? '';
        if (strlen($otp) !== 6) {
            return null;
        }

        $user = $this->findActiveUserByIdentifier($identifier);
        if (!$user) {
            $this->logger->log('user', 0, 'mobile_password_reset_otp_failed', 'OTP verification attempted for unknown or inactive account.', [
                'ip_address' => $ipAddress,
            ]);
            return null;
        }

        $userId = (int) $user['id'];
        $row = $this->db->first(
            'SELECT * FROM mobile_password_reset_otps
             WHERE user_id = :user_id AND used_at IS NULL AND verified_at IS NULL AND expires_at >= NOW()
             ORDER BY id DESC LIMIT 1',
            ['user_id' => $userId]
        );

        if (!$row || (int) ($row['attempts'] ?? 0) >= 5) {
            $this->logger->log('user', $userId, 'mobile_password_reset_otp_failed', 'OTP verification failed: missing, expired, or max attempts reached.', [
                'ip_address' => $ipAddress,
            ]);
            return null;
        }

        if (!password_verify($otp, (string) $row['otp_hash'])) {
            $newAttempts = (int) $row['attempts'] + 1;
            if ($newAttempts >= 5) {
                $this->db->execute(
                    'UPDATE mobile_password_reset_otps SET attempts = :attempts, used_at = NOW() WHERE id = :id',
                    ['attempts' => $newAttempts, 'id' => (int) $row['id']]
                );
            } else {
                $this->db->execute(
                    'UPDATE mobile_password_reset_otps SET attempts = :attempts WHERE id = :id',
                    ['attempts' => $newAttempts, 'id' => (int) $row['id']]
                );
            }
            $this->logger->log('user', $userId, 'mobile_password_reset_otp_failed', 'Invalid mobile password reset OTP submitted.', [
                'reset_id' => (int) $row['id'],
                'attempts' => $newAttempts,
                'ip_address' => $ipAddress,
            ]);
            return null;
        }

        $resetToken = bin2hex(random_bytes(24));
        $resetTokenHash = password_hash($resetToken, PASSWORD_DEFAULT);

        $this->db->execute(
            'UPDATE mobile_password_reset_otps
             SET reset_token_hash = :token_hash, verified_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE)
             WHERE id = :id AND used_at IS NULL',
            ['token_hash' => $resetTokenHash, 'id' => (int) $row['id']]
        );

        $this->logger->log('user', $userId, 'mobile_password_reset_otp_verified', 'Mobile password reset OTP verified.', [
            'reset_id' => (int) $row['id'],
            'ip_address' => $ipAddress,
        ]);

        return [
            'reset_id' => (int) $row['id'],
            'reset_token' => $resetToken,
            'user_id' => $userId,
        ];
    }

    public function completeMobilePasswordReset(int $resetId, string $resetToken, string $newPassword, string $ipAddress): int
    {
        if ($resetId < 1 || trim($resetToken) === '') {
            throw new RuntimeException('This reset session is invalid or expired.');
        }

        $strengthError = $this->validatePasswordStrength($newPassword);
        if ($strengthError !== null) {
            throw new RuntimeException($strengthError);
        }

        $row = $this->db->first(
            'SELECT m.*, u.status
             FROM mobile_password_reset_otps m
             INNER JOIN users u ON u.id = m.user_id
             WHERE m.id = :id AND m.used_at IS NULL AND m.verified_at IS NOT NULL AND m.expires_at >= NOW()
             LIMIT 1',
            ['id' => $resetId]
        );

        if (!$row || ($row['status'] ?? 'inactive') !== 'active' || empty($row['reset_token_hash']) || !password_verify($resetToken, (string) $row['reset_token_hash'])) {
            $this->logger->log('user', (int) ($row['user_id'] ?? 0), 'mobile_password_reset_failed', 'Invalid or expired reset token submitted.', [
                'reset_id' => $resetId,
                'ip_address' => $ipAddress,
            ]);
            throw new RuntimeException('This reset session is invalid or expired.');
        }

        $userId = (int) $row['user_id'];
        $this->db->beginTransaction();
        try {
            $this->db->execute(
                'UPDATE users SET password_hash = :password_hash, security_lock_until = NULL WHERE id = :id',
                ['password_hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $userId]
            );
            $this->db->execute(
                'UPDATE mobile_password_reset_otps SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL',
                ['user_id' => $userId]
            );
            $this->db->execute(
                'UPDATE user_password_reset_tokens SET used_at = NOW() WHERE user_id = :user_id AND used_at IS NULL',
                ['user_id' => $userId]
            );
            $hasMobileTokensTable = (bool) $this->db->first("SHOW TABLES LIKE 'mobile_device_tokens'");
            if ($hasMobileTokensTable) {
                $this->db->execute(
                    'DELETE FROM mobile_device_tokens WHERE user_id = :user_id',
                    ['user_id' => $userId]
                );
            }
            $this->db->commit();
        } catch (Throwable $throwable) {
            $this->db->rollBack();
            throw $throwable;
        }

        $this->logger->log('user', $userId, 'mobile_password_reset_completed', 'Mobile user completed password reset and all device sessions were revoked.', [
            'reset_id' => $resetId,
            'ip_address' => $ipAddress,
        ]);

        return $userId;
    }
}
