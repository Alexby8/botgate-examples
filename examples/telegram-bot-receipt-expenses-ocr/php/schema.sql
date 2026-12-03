CREATE TABLE receipts (
    id INTEGER PRIMARY KEY, owner INTEGER NOT NULL,
    file_unique_id TEXT NOT NULL, sha256 TEXT,
    kopecks INTEGER, day TEXT, category TEXT,
    revision INTEGER NOT NULL DEFAULT 1,
    status TEXT NOT NULL DEFAULT 'review'
);
CREATE UNIQUE INDEX receipts_file ON receipts(owner, file_unique_id);
CREATE UNIQUE INDEX receipts_bytes ON receipts(owner, sha256) WHERE sha256 IS NOT NULL;
