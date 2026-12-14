UPDATE reservations
SET status = 'pending'
WHERE status = 'confirmed';

ALTER TABLE reservations
    ALTER COLUMN status SET DEFAULT 'pending';
