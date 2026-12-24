CREATE TABLE managers (
    account_id INTEGER NOT NULL, user_id INTEGER NOT NULL, chat_id INTEGER NOT NULL,
    PRIMARY KEY (account_id, user_id)
);
CREATE TABLE notices (
    event_key TEXT PRIMARY KEY, account_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
    lead_id INTEGER NOT NULL, state TEXT NOT NULL DEFAULT 'pending', message_id INTEGER,
    attempts INTEGER NOT NULL DEFAULT 0, next_at INTEGER NOT NULL DEFAULT 0
);
INSERT INTO managers VALUES (17, 7, 10001), (17, 8, 10002);
