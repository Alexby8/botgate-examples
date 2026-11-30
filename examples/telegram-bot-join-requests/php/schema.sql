
CREATE TABLE requests (
    id INTEGER PRIMARY KEY,
    update_id INTEGER NOT NULL UNIQUE,
    chat_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    requested_at INTEGER NOT NULL,
    state TEXT NOT NULL DEFAULT 'pending',
    card_state TEXT NOT NULL DEFAULT 'pending',
    card_message INTEGER,
    action TEXT,
    decided_by INTEGER,
    decision_at INTEGER
);
CREATE INDEX latest_request ON requests(chat_id,user_id,requested_at,update_id);
