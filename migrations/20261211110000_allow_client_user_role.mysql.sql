UPDATE `users`
SET `role` = 'admin'
WHERE `role` = 'administrator';

ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('client', 'user', 'manager', 'admin')
        NOT NULL DEFAULT 'client';
