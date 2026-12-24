CREATE TABLE jobs (
    update_id INTEGER PRIMARY KEY, chat INTEGER NOT NULL,
    file_id TEXT NOT NULL, bytes INTEGER NOT NULL,
    state TEXT NOT NULL DEFAULT 'queued', stored TEXT, message_id INTEGER
);
