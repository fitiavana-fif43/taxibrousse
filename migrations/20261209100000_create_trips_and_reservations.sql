CREATE TABLE IF NOT EXISTS trips (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    origin VARCHAR(150) NOT NULL CHECK (length(trim(origin)) > 0),
    destination VARCHAR(150) NOT NULL CHECK (length(trim(destination)) > 0),
    departure_at TEXT NOT NULL,
    arrival_at TEXT,
    operator_name VARCHAR(255) NOT NULL CHECK (length(trim(operator_name)) > 0),
    vehicle_name VARCHAR(255) NOT NULL CHECK (length(trim(vehicle_name)) > 0),
    price INTEGER NOT NULL CHECK (typeof(price) = 'integer' AND price > 0),
    capacity INTEGER NOT NULL CHECK (typeof(capacity) = 'integer' AND capacity > 0),
    seats_available INTEGER NOT NULL
        CHECK (typeof(seats_available) = 'integer' AND seats_available >= 0 AND seats_available <= capacity),
    created_by INTEGER NOT NULL,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL,
    CHECK (arrival_at IS NULL OR arrival_at > departure_at),
    FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_trips_departure_at
    ON trips (departure_at);

CREATE TABLE IF NOT EXISTS reservations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reference VARCHAR(32) NOT NULL UNIQUE,
    request_token_hash CHAR(64) NOT NULL UNIQUE,
    user_id INTEGER NOT NULL,
    trip_id INTEGER NOT NULL,
    seats INTEGER NOT NULL CHECK (typeof(seats) = 'integer' AND seats > 0),
    unit_price INTEGER NOT NULL CHECK (typeof(unit_price) = 'integer' AND unit_price > 0),
    created_at TEXT NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
    FOREIGN KEY (trip_id) REFERENCES trips (id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_reservations_user_created
    ON reservations (user_id, created_at);

CREATE INDEX IF NOT EXISTS idx_reservations_trip_id
    ON reservations (trip_id);
