CREATE TABLE users_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name VARCHAR(255) NOT NULL DEFAULT '',
    last_name VARCHAR(255) NOT NULL DEFAULT '',
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'user'
        CHECK (role IN ('user', 'manager')),
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (is_active IN (0, 1))
);

CREATE TABLE password_reset_tokens_backup (
    email VARCHAR(254) PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at TEXT NOT NULL
);

INSERT INTO password_reset_tokens_backup (email, token_hash, expires_at)
SELECT email, token_hash, expires_at FROM password_reset_tokens;

INSERT INTO users_new (
    id,
    first_name,
    last_name,
    email,
    password_hash,
    created_at,
    updated_at,
    role,
    is_active
)
SELECT
    id,
    first_name,
    last_name,
    email,
    password_hash,
    created_at,
    updated_at,
    CASE
        WHEN role IN ('manager', 'admin', 'administrator') THEN 'manager'
        ELSE 'user'
    END,
    is_active
FROM users;

DROP TABLE password_reset_tokens;
DROP TABLE users;
ALTER TABLE users_new RENAME TO users;

CREATE TABLE password_reset_tokens (
    email VARCHAR(254) PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    FOREIGN KEY (email) REFERENCES users (email) ON DELETE CASCADE
);

INSERT INTO password_reset_tokens (email, token_hash, expires_at)
SELECT email, token_hash, expires_at FROM password_reset_tokens_backup;

DROP TABLE password_reset_tokens_backup;
