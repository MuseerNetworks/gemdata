-- Explicitly disable admin 2FA and revoke stored recovery codes.
UPDATE admins
SET two_factor_enabled = 0,
    two_factor_secret = NULL;

DELETE FROM admin_two_factor_recovery_codes;
