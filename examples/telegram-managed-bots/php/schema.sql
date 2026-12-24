CREATE TABLE accounts (id INTEGER PRIMARY KEY, admin INTEGER NOT NULL, hours TEXT NOT NULL);
CREATE TABLE events (update_id INTEGER PRIMARY KEY);
CREATE TABLE bots (
    bot INTEGER PRIMARY KEY, owner INTEGER NOT NULL,
    account INTEGER, state TEXT NOT NULL
);
CREATE UNIQUE INDEX one_current_bot ON bots(account) WHERE state <> 'disabled';
