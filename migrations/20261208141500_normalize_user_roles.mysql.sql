ALTER TABLE `users`
    ADD COLUMN `first_name` VARCHAR(255) NOT NULL DEFAULT '',
    ADD COLUMN `last_name` VARCHAR(255) NOT NULL DEFAULT '';

UPDATE `users`
SET `role` = CASE
    WHEN `role` IN ('manager', 'admin', 'administrator') THEN 'manager'
    ELSE 'user'
END;

ALTER TABLE `users`
    DROP CHECK `users_role_check`,
    MODIFY COLUMN `role` ENUM('user', 'manager') NOT NULL DEFAULT 'user';
