CREATE TABLE IF NOT EXISTS "#__cmsmanager_connector" (
  "setting" varchar(24) NOT NULL PRIMARY KEY,
  "value" varchar(128) NOT NULL
);
INSERT INTO "#__cmsmanager_connector" ("setting", "value") VALUES ('enabled','0'), ('hash',''), ('last_access','0')
ON CONFLICT ("setting") DO NOTHING;
