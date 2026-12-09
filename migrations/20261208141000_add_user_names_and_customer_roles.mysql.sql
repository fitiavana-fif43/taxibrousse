ALTER TABLE `users`
    ADD COLUMN `first_name` VARCHAR(255) NOT NULL DEFAULT '',
    ADD COLUMN `last_name` VARCHAR(255) NOT NULL DEFAULT '';

ALTER TABLE `users`
    DROP CHECK `users_role_check`;

UPDATE `users`
SET `role` = CASE `role`
    WHEN 'administrator' THEN 'admin'
    ELSE `role`
END;

ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('client', 'user', 'manager', 'admin')
        NOT NULL DEFAULT 'client';
