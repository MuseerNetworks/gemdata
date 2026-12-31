-- 6-digit mobile login passcode columns on users.
ALTER TABLE users
    ADD COLUMN login_pin_hash VARCHAR(255) NULL AFTER transaction_pin_hash,
    ADD COLUMN login_pin_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER login_pin_hash,
    ADD COLUMN login_pin_locked_until DATETIME NULL AFTER login_pin_attempts;
