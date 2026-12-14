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
