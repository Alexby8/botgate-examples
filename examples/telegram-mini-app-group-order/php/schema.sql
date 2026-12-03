CREATE TABLE lunches (
    id INTEGER PRIMARY KEY, organizer INTEGER NOT NULL, invite_hash TEXT UNIQUE,
    expires INTEGER NOT NULL, version INTEGER NOT NULL DEFAULT 0,
    state TEXT NOT NULL DEFAULT 'open', snapshot TEXT, total INTEGER
);
CREATE TABLE members (
    lunch_id INTEGER NOT NULL, person INTEGER NOT NULL,
    PRIMARY KEY (lunch_id, person)
);
CREATE TABLE menu (id INTEGER PRIMARY KEY, name TEXT NOT NULL, price INTEGER NOT NULL);
CREATE TABLE lunch_lines (
    lunch_id INTEGER NOT NULL, person INTEGER NOT NULL, dish INTEGER NOT NULL,
    qty INTEGER NOT NULL CHECK (qty BETWEEN 1 AND 20),
    PRIMARY KEY (lunch_id, person, dish)
);
INSERT INTO menu VALUES (1, 'Суп', 24000), (2, 'Сэндвич', 31000);
CREATE TABLE profiles (person INTEGER PRIMARY KEY, name TEXT NOT NULL);
