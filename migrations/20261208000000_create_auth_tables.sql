CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    email VARCHAR(254) PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    FOREIGN KEY (email) REFERENCES users (email) ON DELETE CASCADE
);
