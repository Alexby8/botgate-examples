
CREATE TABLE leads (
    request_id TEXT PRIMARY KEY,
    name TEXT NOT NULL,
    subject TEXT NOT NULL,
    created_utc TEXT NOT NULL
);
CREATE TABLE exports (
    request_id TEXT PRIMARY KEY REFERENCES leads(request_id),
    state TEXT NOT NULL DEFAULT 'pending',
    attempts INTEGER NOT NULL DEFAULT 0,
    available_at INTEGER NOT NULL DEFAULT 0,
    claimed_at INTEGER,
    remote_id TEXT,
    error_code TEXT
);
CREATE INDEX exports_due ON exports(state, available_at);
