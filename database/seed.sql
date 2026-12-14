PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

INSERT INTO users (
    first_name,
    last_name,
    email,
    password_hash,
    created_at,
    updated_at,
    role,
    is_active
)
VALUES (
    'Demo',
    'Client',
    'demo@example.test',
    '$2y$10$qqCDRoDXwnWMiuxhk7GGvOJJ/UzM5FeXnj9hxc/qGetlOh5wsf0Yy',
    datetime('now'),
    datetime('now'),
    'client',
    1
);

INSERT INTO users (
    first_name,
    last_name,
    email,
    password_hash,
    created_at,
    updated_at,
    role,
    is_active
)
VALUES
    (
        'Démo',
        'Client 01',
        'client01@example.test',
        '$2y$10$qqCDRoDXwnWMiuxhk7GGvOJJ/UzM5FeXnj9hxc/qGetlOh5wsf0Yy',
        datetime('now'),
        datetime('now'),
        'client',
        1
    ),
    (
        'Démo',
        'Client 02',
        'client02@example.test',
        '$2y$10$qqCDRoDXwnWMiuxhk7GGvOJJ/UzM5FeXnj9hxc/qGetlOh5wsf0Yy',
        datetime('now'),
        datetime('now'),
        'client',
        1
    ),
    (
        'Démo',
        'Client 03',
        'client03@example.test',
        '$2y$10$qqCDRoDXwnWMiuxhk7GGvOJJ/UzM5FeXnj9hxc/qGetlOh5wsf0Yy',
        datetime('now'),
        datetime('now'),
        'client',
        1
    );

INSERT INTO user_preferences (user_id)
SELECT id FROM users;

INSERT INTO trips (
    origin,
    destination,
    departure_at,
    arrival_at,
    operator_name,
    vehicle_name,
    price,
    capacity,
    seats_available,
    created_by,
    created_at,
    updated_at
)
VALUES (
    'Antananarivo',
    'Mahajanga',
    datetime('now', '+1 day'),
    datetime('now', '+1 day', '+10 hours'),
    'Transport Démo',
    'Sprinter',
    50000,
    28,
    25,
    1,
    datetime('now'),
    datetime('now')
);

INSERT INTO reservations (
    reference,
    request_token_hash,
    user_id,
    trip_id,
    seats,
    unit_price,
    status,
    created_at
)
VALUES (
    'TB-DEMO-000001',
    lower(hex(randomblob(32))),
    2,
    1,
    3,
    50000,
    'pending',
    datetime('now')
);

INSERT INTO posts (title, content, created_at, updated_at) VALUES
    ('Bienvenue', 'Première publication de démonstration.', datetime('now'), datetime('now')),
    ('Exemple FlightPHP', 'Publication de démonstration stockée dans SQLite.', datetime('now'), datetime('now'));

INSERT INTO _migrations (name, applied_at) VALUES
    ('20240803000000_create_posts.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261208000000_create_auth_tables.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261208104400_add_user_roles_and_status.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261208141000_add_user_names_and_customer_roles.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261208141100_create_categories_products.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261208141400_add_user_roles.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261208141500_normalize_user_roles.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261209100000_create_trips_and_reservations.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261209100100_add_user_phone.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261211110000_allow_client_user_role.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261214110000_add_trash_and_restore.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261214111000_create_trash_audit_log.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261214113000_add_reservation_confirmation_status.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261214113600_reset_automatic_reservation_confirmations.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261214120000_create_user_preferences.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'));

COMMIT;
