PRAGMA foreign_keys = ON;

CREATE TABLE profiles (
    owner INTEGER PRIMARY KEY,
    display_name TEXT NOT NULL
);
CREATE TABLE attachments (
    id INTEGER PRIMARY KEY,
    owner INTEGER NOT NULL REFERENCES profiles(owner) ON DELETE CASCADE,
    body BLOB NOT NULL
);
CREATE TABLE reminders (
    id INTEGER PRIMARY KEY,
    owner INTEGER NOT NULL REFERENCES profiles(owner) ON DELETE CASCADE,
    due_at INTEGER NOT NULL
);
CREATE TABLE delete_requests (
    owner INTEGER PRIMARY KEY REFERENCES profiles(owner) ON DELETE CASCADE,
    digest TEXT NOT NULL,
    expires_at INTEGER NOT NULL
);
