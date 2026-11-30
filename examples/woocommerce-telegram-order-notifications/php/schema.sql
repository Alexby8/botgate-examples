
CREATE TABLE notifications (
    order_id INTEGER PRIMARY KEY,
    delivery_id TEXT NOT NULL,
    message TEXT NOT NULL,
    created_at INTEGER NOT NULL,
    state TEXT NOT NULL DEFAULT 'pending',
    due_at INTEGER NOT NULL DEFAULT 0,
    attempts INTEGER NOT NULL DEFAULT 0,
    message_id INTEGER
);
CREATE INDEX notifications_due ON notifications(state,due_at);
