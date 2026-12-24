CREATE TABLE reports (
    update_id INTEGER PRIMARY KEY,
    actor INTEGER NOT NULL,
    minute INTEGER NOT NULL,
    state TEXT NOT NULL
);
CREATE INDEX report_window ON reports(minute, actor, state);
CREATE INDEX report_open ON reports(state);
