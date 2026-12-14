CREATE TABLE reservations_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reference VARCHAR(32) NOT NULL UNIQUE,
    request_token_hash CHAR(64) NOT NULL UNIQUE,
    user_id INTEGER NOT NULL,
    trip_id INTEGER NOT NULL,
    seats INTEGER NOT NULL CHECK (typeof(seats) = 'integer' AND seats > 0),
    unit_price INTEGER NOT NULL CHECK (typeof(unit_price) = 'integer' AND unit_price > 0),
    status TEXT NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'confirmed')),
    created_at TEXT NOT NULL,
    deleted_at TEXT,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
    FOREIGN KEY (trip_id) REFERENCES trips (id) ON DELETE RESTRICT
);

INSERT INTO reservations_new (
    id, reference, request_token_hash, user_id, trip_id, seats, unit_price, status, created_at, deleted_at
)
SELECT id, reference, request_token_hash, user_id, trip_id, seats, unit_price, 'pending', created_at, deleted_at
FROM reservations;

DROP TABLE reservations;
ALTER TABLE reservations_new RENAME TO reservations;

CREATE INDEX idx_reservations_user_created ON reservations (user_id, created_at);
CREATE INDEX idx_reservations_trip_id ON reservations (trip_id);
CREATE INDEX idx_reservations_deleted_at ON reservations (deleted_at);
