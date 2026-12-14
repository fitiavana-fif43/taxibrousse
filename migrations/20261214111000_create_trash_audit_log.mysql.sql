CREATE TABLE `trash_audit_log` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `action` VARCHAR(32) NOT NULL,
    `item_type` VARCHAR(32) NOT NULL,
    `item_id` BIGINT UNSIGNED NOT NULL,
    `item_label` TEXT NOT NULL,
    `actor_user_id` BIGINT UNSIGNED NULL,
    `actor_email` VARCHAR(254) NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_trash_audit_log_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
