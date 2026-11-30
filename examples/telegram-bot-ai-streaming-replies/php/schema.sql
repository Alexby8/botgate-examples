CREATE TABLE generations (
 id INTEGER PRIMARY KEY AUTOINCREMENT, chat_id INTEGER NOT NULL, prompt TEXT NOT NULL,
 state TEXT NOT NULL, cancelled INTEGER NOT NULL DEFAULT 0,
 partial TEXT NOT NULL DEFAULT '', result_kind TEXT, created_at INTEGER NOT NULL
);
CREATE UNIQUE INDEX one_active ON generations(chat_id) WHERE state IN ('queued','running','ready');
