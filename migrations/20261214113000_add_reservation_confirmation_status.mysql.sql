ALTER TABLE `reservations`
    ADD COLUMN `status` VARCHAR(16) NOT NULL DEFAULT 'confirmed',
    ADD CONSTRAINT `reservations_status_check`
        CHECK (`status` IN ('pending', 'confirmed'));
