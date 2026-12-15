-- OkayNAuto database roles
-- Run this ONCE as a PostgreSQL superuser (e.g. postgres) BEFORE restoring
-- okaynauto-YYYY-MM-DD.dump. pg_dump does not save roles, but the backup
-- gives table rights to these roles, so they must exist first.
--
--   psql -U postgres -d postgres -f roles.sql
--
-- Safe to run more than once. No passwords are stored here: set them
-- afterwards (see README.md).

DO $$
BEGIN
    -- Owner of every table, function and procedure in the backup.
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okaynauto') THEN
        CREATE ROLE okaynauto LOGIN CREATEDB;
    END IF;

    -- Group roles (cannot log in). Rights in the backup are given to these.
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okn_app') THEN
        CREATE ROLE okn_app NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okn_readonly') THEN
        CREATE ROLE okn_readonly NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okn_owner') THEN
        CREATE ROLE okn_owner NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okn_cashier') THEN
        CREATE ROLE okn_cashier NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okn_inventory_billing') THEN
        CREATE ROLE okn_inventory_billing NOLOGIN;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okn_test_fixtures') THEN
        CREATE ROLE okn_test_fixtures NOLOGIN;
    END IF;

    -- The website's login. It can only switch into one staff role at a time.
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okaynauto_web') THEN
        CREATE ROLE okaynauto_web LOGIN INHERIT NOSUPERUSER NOCREATEDB NOCREATEROLE
            NOREPLICATION NOBYPASSRLS CONNECTION LIMIT 50;
    END IF;

    -- Standby server login for high availability (streaming replication).
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'okn_replica') THEN
        CREATE ROLE okn_replica LOGIN REPLICATION;
    END IF;
END
$$;

-- Staff roles get the shared app rights.
GRANT okn_app TO okn_owner;
GRANT okn_app TO okn_cashier;
GRANT okn_app TO okn_inventory_billing;
GRANT okn_app TO okn_test_fixtures;

-- The website login gets the shared rights directly, and may SET ROLE into a
-- staff role without holding that role's rights all the time.
GRANT okn_app TO okaynauto_web;
GRANT okn_owner             TO okaynauto_web WITH INHERIT FALSE, SET TRUE;
GRANT okn_cashier           TO okaynauto_web WITH INHERIT FALSE, SET TRUE;
GRANT okn_inventory_billing TO okaynauto_web WITH INHERIT FALSE, SET TRUE;
GRANT okn_test_fixtures     TO okaynauto_web WITH INHERIT FALSE, SET TRUE;

-- Lets the owner see replication status on the dashboard.
GRANT pg_monitor TO okaynauto;
