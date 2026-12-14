CREATE TABLE `user_preferences` (
    `user_id` INT UNSIGNED NOT NULL,
    `language` VARCHAR(5) NOT NULL DEFAULT 'fr',
    `notifications_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (`user_id`),
    CONSTRAINT `user_preferences_language_check`
        CHECK (`language` IN ('fr', 'mg')),
    CONSTRAINT `user_preferences_notifications_check`
        CHECK (`notifications_enabled` IN (0, 1)),
    CONSTRAINT `user_preferences_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `user_preferences` (`user_id`)
SELECT `id` FROM `users`;
