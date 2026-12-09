CREATE TABLE IF NOT EXISTS `trips` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `origin` VARCHAR(150) NOT NULL,
    `destination` VARCHAR(150) NOT NULL,
    `departure_at` DATETIME NOT NULL,
    `arrival_at` DATETIME NULL,
    `operator_name` VARCHAR(255) NOT NULL,
    `vehicle_name` VARCHAR(255) NOT NULL,
    `price` BIGINT UNSIGNED NOT NULL,
    `capacity` INT UNSIGNED NOT NULL,
    `seats_available` INT UNSIGNED NOT NULL,
    `created_by` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_trips_departure_at` (`departure_at`),
    CONSTRAINT `trips_created_by_fk`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `trips_capacity_check` CHECK (`capacity` > 0),
    CONSTRAINT `trips_seats_available_check`
        CHECK (`seats_available` >= 0 AND `seats_available` <= `capacity`),
    CONSTRAINT `trips_price_check` CHECK (`price` > 0),
    CONSTRAINT `trips_arrival_check`
        CHECK (`arrival_at` IS NULL OR `arrival_at` > `departure_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `reservations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reference` VARCHAR(32) NOT NULL,
    `request_token_hash` CHAR(64) NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `trip_id` BIGINT UNSIGNED NOT NULL,
    `seats` INT UNSIGNED NOT NULL,
    `unit_price` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `reservations_reference_unique` (`reference`),
    UNIQUE KEY `reservations_request_token_unique` (`request_token_hash`),
    KEY `idx_reservations_user_created` (`user_id`, `created_at`),
    KEY `idx_reservations_trip_id` (`trip_id`),
    CONSTRAINT `reservations_user_fk`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `reservations_trip_fk`
        FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `reservations_seats_check` CHECK (`seats` > 0),
    CONSTRAINT `reservations_unit_price_check` CHECK (`unit_price` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
