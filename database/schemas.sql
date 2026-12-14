PRAGMA foreign_keys = ON;

CREATE TABLE _migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    applied_at TEXT NOT NULL
);

CREATE TABLE users (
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
    phone VARCHAR(32) NOT NULL DEFAULT '',
    deleted_at TEXT
);

CREATE TABLE user_preferences (
    user_id INTEGER PRIMARY KEY,
    language TEXT NOT NULL DEFAULT 'fr'
        CHECK (language IN ('fr', 'mg')),
    notifications_enabled INTEGER NOT NULL DEFAULT 1
        CHECK (notifications_enabled IN (0, 1)),
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE password_reset_tokens (
    email VARCHAR(254) PRIMARY KEY,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    FOREIGN KEY (email) REFERENCES users (email) ON DELETE CASCADE
);

CREATE TABLE posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    content TEXT,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE
        CHECK (length(trim(name)) > 0),
    deleted_at TEXT
);

CREATE TABLE products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL
        CHECK (length(trim(name)) > 0),
    description TEXT NOT NULL,
    price NUMERIC NOT NULL
        CHECK (typeof(price) IN ('integer', 'real') AND price >= 0),
    stock INTEGER NOT NULL
        CHECK (typeof(stock) = 'integer' AND stock >= 0),
    category_id INTEGER NOT NULL,
    FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT
);

CREATE INDEX idx_products_category_id ON products (category_id);

CREATE TABLE trips (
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
    deleted_at TEXT,
    CHECK (arrival_at IS NULL OR arrival_at > departure_at),
    FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT
);

CREATE INDEX idx_trips_departure_at ON trips (departure_at);

CREATE TABLE reservations (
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

CREATE INDEX idx_reservations_user_created ON reservations (user_id, created_at);
CREATE INDEX idx_reservations_trip_id ON reservations (trip_id);
CREATE INDEX idx_reservations_deleted_at ON reservations (deleted_at);
CREATE INDEX idx_trips_deleted_at ON trips (deleted_at);
CREATE INDEX idx_users_deleted_at ON users (deleted_at);
CREATE INDEX idx_categories_deleted_at ON categories (deleted_at);

CREATE TABLE trash_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    action TEXT NOT NULL CHECK (action IN ('restore', 'permanent_delete')),
    item_type TEXT NOT NULL,
    item_id INTEGER NOT NULL,
    item_label TEXT NOT NULL,
    actor_user_id INTEGER,
    actor_email TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE INDEX idx_trash_audit_log_created_at ON trash_audit_log (created_at);
