CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE
        CHECK (length(trim(name)) > 0)
);

CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL
        CHECK (length(trim(name)) > 0),
    description TEXT NOT NULL,
    price NUMERIC NOT NULL
        CHECK (
            typeof(price) IN ('integer', 'real')
            AND price >= 0
        ),
    stock INTEGER NOT NULL
        CHECK (
            typeof(stock) = 'integer'
            AND stock >= 0
        ),
    category_id INTEGER NOT NULL,
    FOREIGN KEY (category_id)
        REFERENCES categories (id)
        ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_products_category_id
    ON products (category_id);
