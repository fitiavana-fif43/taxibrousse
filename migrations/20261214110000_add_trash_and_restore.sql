ALTER TABLE reservations ADD COLUMN deleted_at TEXT NULL;
ALTER TABLE trips ADD COLUMN deleted_at TEXT NULL;
ALTER TABLE users ADD COLUMN deleted_at TEXT NULL;
ALTER TABLE categories ADD COLUMN deleted_at TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_reservations_deleted_at ON reservations (deleted_at);
CREATE INDEX IF NOT EXISTS idx_trips_deleted_at ON trips (deleted_at);
CREATE INDEX IF NOT EXISTS idx_users_deleted_at ON users (deleted_at);
CREATE INDEX IF NOT EXISTS idx_categories_deleted_at ON categories (deleted_at);
