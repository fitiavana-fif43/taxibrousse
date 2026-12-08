PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

INSERT INTO users (email, password_hash, created_at, updated_at)
VALUES (
    'demo@example.test',
    '$2y$10$qqCDRoDXwnWMiuxhk7GGvOJJ/UzM5FeXnj9hxc/qGetlOh5wsf0Yy',
    datetime('now'),
    datetime('now')
);

INSERT INTO posts (title, content, created_at, updated_at) VALUES
    ('Bienvenue', 'Première publication de démonstration.', datetime('now'), datetime('now')),
    ('Exemple FlightPHP', 'Publication de démonstration stockée dans SQLite.', datetime('now'), datetime('now'));

INSERT INTO _migrations (name, applied_at) VALUES
    ('20240803000000_create_posts.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    ('20261208000000_create_auth_tables.sql', strftime('%Y-%m-%dT%H:%M:%fZ', 'now'));

COMMIT;
