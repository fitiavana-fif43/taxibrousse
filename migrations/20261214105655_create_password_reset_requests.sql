CREATE TABLE IF NOT EXISTS password_reset_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email VARCHAR(254) NOT NULL UNIQUE,
    requested_at TEXT NOT NULL,
    code_hash VARCHAR(255),
    expires_at TEXT,
    attempts INTEGER NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5),
    issued_by INTEGER,
    used_at TEXT,
    FOREIGN KEY (email) REFERENCES users (email) ON DELETE CASCADE,
    FOREIGN KEY (issued_by) REFERENCES users (id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS password_reset_requests_pending_idx
    ON password_reset_requests (used_at, requested_at);
