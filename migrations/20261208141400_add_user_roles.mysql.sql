ALTER TABLE `users`
ADD COLUMN `role` ENUM('user', 'manager') NOT NULL DEFAULT 'user';
