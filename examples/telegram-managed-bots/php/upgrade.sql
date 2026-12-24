BEGIN IMMEDIATE;
ALTER TABLE accounts ADD COLUMN hours TEXT NOT NULL DEFAULT '';
ALTER TABLE bots RENAME TO bots_old;
CREATE TABLE bots (
    bot INTEGER PRIMARY KEY, owner INTEGER NOT NULL,
    account INTEGER, state TEXT NOT NULL
);
CREATE UNIQUE INDEX one_current_bot ON bots(account) WHERE state <> 'disabled';
INSERT INTO bots SELECT bot,owner,account,state FROM bots_old;
DROP TABLE bots_old;
COMMIT;
