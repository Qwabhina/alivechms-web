-- MariaDB 10.4+. Existing attendance records represent check-ins.
-- DDL commits implicitly. Apply before deploying the corresponding PHP changes.
ALTER TABLE church_event
    ADD COLUMN IF NOT EXISTS Deleted tinyint(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS DeletedAt datetime DEFAULT NULL;

ALTER TABLE event_attendance
    ADD COLUMN IF NOT EXISTS Status varchar(20) NOT NULL DEFAULT 'Present';
