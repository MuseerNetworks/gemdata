-- Admin-controlled service visibility and purchase availability.
ALTER TABLE services
    ADD COLUMN is_visible TINYINT(1) NOT NULL DEFAULT 1 AFTER is_enabled,
    ADD COLUMN is_purchasable TINYINT(1) NOT NULL DEFAULT 1 AFTER is_visible,
    ADD COLUMN maintenance_message VARCHAR(255) NULL AFTER is_purchasable;
