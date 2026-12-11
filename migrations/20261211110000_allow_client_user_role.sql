PRAGMA foreign_keys = OFF;

CREATE TABLE users_role_migration (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name VARCHAR(255) NOT NULL DEFAULT '',
    last_name VARCHAR(255) NOT NULL DEFAULT '',
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'client'
        CHECK (role IN ('client', 'user', 'manager', 'admin')),
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (is_active IN (0, 1)),
    phone VARCHAR(32) NOT NULL DEFAULT ''
);

INSERT INTO users_role_migration (
    id,
    first_name,
    last_name,
    email,
    password_hash,
    created_at,
    updated_at,
    role,
    is_active,
    phone
)
SELECT
    id,
    first_name,
    last_name,
    email,
    password_hash,
    created_at,
    updated_at,
    CASE role
        WHEN 'administrator' THEN 'admin'
        ELSE role
    END,
    is_active,
    phone
FROM users;

DROP TABLE users;
ALTER TABLE users_role_migration RENAME TO users;
