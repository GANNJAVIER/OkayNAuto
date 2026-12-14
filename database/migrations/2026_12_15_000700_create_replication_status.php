<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * High availability monitoring: laptop B keeps a standby copy of the database by
 * streaming replication (asynchronous, replication slot "laptop_b", login
 * okn_replica; set up by hand, see docs/HIGH-AVAILABILITY.md).
 *
 * replication_status() tells the website whether the database it is connected
 * to is the primary or a standby, and how each standby is doing (streaming, how
 * far behind, when it last answered). Backup & Restore shows it. Reading other
 * logins' replication connections needs pg_monitor, so the function runs as the
 * table owner, which is made a member of pg_monitor.
 */
return new class extends Migration
{
    public function up(): void
    {
        // pg_monitor lets the owner read pg_stat_replication in full. Only a superuser
        // (or a role with ADMIN on pg_monitor) can grant it; without it the function still
        // works, but shows a standby's address and lag only to a superuser.
        DB::unprepared(<<<'SQL'
            DO $$
            BEGIN
                IF (SELECT rolsuper FROM pg_roles WHERE rolname = current_user) THEN
                    EXECUTE format('GRANT pg_monitor TO %I', current_user);
                END IF;
            END $$;
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION replication_status()
            RETURNS TABLE (
                server_role text, server_address text,
                standby_name text, standby_address text, state text, sync_state text,
                behind_bytes bigint, replay_lag interval, last_reply timestamptz,
                slot_name text, slot_active boolean, slot_wal_status text
            )
            LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = pg_catalog, pg_temp AS $$
            DECLARE
                v_role text := CASE WHEN pg_is_in_recovery() THEN 'standby' ELSE 'primary' END;
                v_address text := host(inet_server_addr());
            BEGIN
                -- On a standby there are no standbys of its own to list (and no current WAL position).
                IF v_role = 'primary' THEN
                    RETURN QUERY
                    SELECT v_role, v_address, r.application_name::text, host(r.client_addr), r.state, r.sync_state,
                           pg_wal_lsn_diff(pg_current_wal_lsn(), r.replay_lsn)::bigint, r.replay_lag, r.reply_time,
                           s.slot_name::text, s.active, s.wal_status
                    FROM pg_stat_replication r
                    FULL JOIN (SELECT * FROM pg_replication_slots WHERE slot_type = 'physical') s ON s.active_pid = r.pid
                    ORDER BY s.slot_name, r.client_addr;
                END IF;
                IF NOT FOUND OR v_role = 'standby' THEN
                    RETURN QUERY SELECT v_role, v_address, NULL::text, NULL::text, NULL::text, NULL::text,
                                        NULL::bigint, NULL::interval, NULL::timestamptz, NULL::text, NULL::boolean, NULL::text;
                END IF;
            END $$;

            REVOKE EXECUTE ON FUNCTION replication_status() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION replication_status() TO okn_owner, okn_readonly;
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS replication_status()');
    }
};
