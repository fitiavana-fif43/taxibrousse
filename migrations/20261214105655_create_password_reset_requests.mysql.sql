CREATE TABLE IF NOT EXISTS `password_reset_requests` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(254) NOT NULL,
    `requested_at` DATETIME NOT NULL,
    `code_hash` VARCHAR(255) NULL,
    `expires_at` DATETIME NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `issued_by` INT UNSIGNED NULL,
    `used_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `password_reset_requests_email_unique` (`email`),
    KEY `password_reset_requests_pending_idx` (`used_at`, `requested_at`),
    CONSTRAINT `password_reset_requests_user_fk`
        FOREIGN KEY (`email`) REFERENCES `users` (`email`) ON DELETE CASCADE,
    CONSTRAINT `password_reset_requests_issuer_fk`
        FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
