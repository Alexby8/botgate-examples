CREATE TABLE notes (
    id INTEGER PRIMARY KEY, owner INTEGER NOT NULL, chat INTEGER NOT NULL,
    msg INTEGER NOT NULL, body TEXT NOT NULL, project TEXT,
    state TEXT NOT NULL DEFAULT 'draft', page_id TEXT, url TEXT,
    UNIQUE (chat, msg)
);
