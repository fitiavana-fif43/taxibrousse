ALTER TABLE `users`
    ADD COLUMN `role` VARCHAR(32) NOT NULL DEFAULT 'user',
    ADD COLUMN `is_active` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    ADD CONSTRAINT `users_role_check`
        CHECK (`role` IN ('user', 'manager', 'administrator')),
    ADD CONSTRAINT `users_is_active_check`
        CHECK (`is_active` IN (0, 1));
