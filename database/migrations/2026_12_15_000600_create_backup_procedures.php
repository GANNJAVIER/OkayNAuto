<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backup & Restore for real (backend phase 5): the files are made with pg_dump
 * and restored with pg_restore by App\Services\Admin\BackupService; their
 * history is written only through the owner-only procedures below, like every
 * other write (see …000500_create_write_procedures.php).
 *
 * backups.folder keeps where each file was written, so a backup can still be
 * downloaded or restored after the backup folder is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE backups ADD COLUMN folder varchar(255)');

        DB::unprepared(str_replace('{{definer}}', 'LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp', self::SQL));

        foreach (self::ROUTINES as $signature) {
            DB::statement("REVOKE EXECUTE ON ROUTINE $signature FROM PUBLIC");
            DB::statement("GRANT EXECUTE ON ROUTINE $signature TO okn_owner");
        }
    }

    public function down(): void
    {
        foreach (self::ROUTINES as $signature) {
            DB::statement("DROP ROUTINE IF EXISTS $signature");
        }
        DB::statement('ALTER TABLE backups DROP COLUMN folder');
    }

    /** Owner only: System Administration is the owner's (admin_manage). */
    private const ROUTINES = [
        'backup_add(bigint, text, text, text, text, bigint, timestamp, timestamp, timestamp, text, text, bigint)',
        'backup_delete(bigint, bigint)',
        'backup_schedule_save(bigint, boolean, time, integer, text, boolean, text)',
        'backup_restore_add(bigint, bigint, text, timestamp, bigint, text, text, text, timestamp, timestamp)',
        'backup_history_keep(bigint, jsonb, jsonb, jsonb)',
    ];

    private const SQL = <<<'SQL'
        -- One backup attempt, after pg_dump finished or failed. No actor: the daily automatic backup.
        CREATE OR REPLACE PROCEDURE backup_add(p_actor bigint, p_file_name text, p_folder text, p_type text, p_status text,
            p_size_bytes bigint, p_started_at timestamp, p_finished_at timestamp, p_usb_copied_at timestamp,
            p_error text, p_note text, INOUT p_id bigint DEFAULT NULL)
        {{definer}} AS $$
        BEGIN
            IF p_actor IS NOT NULL THEN
                PERFORM okn_actor(p_actor, 'owner');
            ELSIF p_type <> 'automatic' THEN
                PERFORM okn_fail('Only the daily schedule backs up without a signed-in owner.');
            END IF;
            IF p_type IS NULL OR p_type NOT IN ('automatic', 'manual', 'before_restore') THEN
                PERFORM okn_fail(format('Unknown backup type "%s".', p_type));
            END IF;
            IF p_status IS NULL OR p_status NOT IN ('completed', 'failed') THEN
                PERFORM okn_fail(format('Unknown backup status "%s".', p_status));
            END IF;
            IF p_file_name IS NULL OR p_file_name !~ '^[A-Za-z0-9][A-Za-z0-9._-]{0,119}$' THEN
                PERFORM okn_fail('A backup file name has only letters, digits, dots and dashes.');
            END IF;
            IF okn_blank(p_folder) IS NULL THEN PERFORM okn_fail('A backup needs the folder it was saved in.', 'location'); END IF;
            IF p_started_at IS NULL OR p_started_at > localtimestamp + interval '5 minutes' THEN
                PERFORM okn_fail('A backup cannot start in the future.');
            END IF;
            IF p_status = 'completed' AND (p_size_bytes IS NULL OR p_size_bytes <= 0 OR p_finished_at IS NULL) THEN
                PERFORM okn_fail('A completed backup needs its file size and end time.');
            END IF;
            IF p_status = 'failed' AND okn_blank(p_error) IS NULL THEN
                PERFORM okn_fail('A failed backup needs the reason it failed.');
            END IF;
            BEGIN
                INSERT INTO backups (file_name, folder, type, status, size_bytes, started_at, finished_at, usb_copied_at, error, note, created_by)
                VALUES (p_file_name, left(btrim(p_folder), 255), p_type, p_status,
                        CASE WHEN p_status = 'completed' THEN p_size_bytes END, p_started_at, p_finished_at,
                        CASE WHEN p_status = 'completed' THEN p_usb_copied_at END,
                        CASE WHEN p_status = 'failed' THEN left(btrim(p_error), 500) END, left(okn_blank(p_note), 500), p_actor)
                RETURNING id INTO p_id;
            EXCEPTION WHEN unique_violation THEN
                PERFORM okn_fail(format('There is already a backup named %s.', p_file_name));
            END;
        END $$;

        -- Removes a backup from the history (the service deletes its file). The newest good backup always stays.
        -- No actor: the daily schedule removing automatic backups beyond the number to keep.
        CREATE OR REPLACE PROCEDURE backup_delete(p_actor bigint, p_id bigint)
        {{definer}} AS $$
        DECLARE
            v backups;
        BEGIN
            IF p_actor IS NOT NULL THEN PERFORM okn_actor(p_actor, 'owner'); END IF;
            SELECT * INTO v FROM backups WHERE id = p_id FOR UPDATE;
            IF NOT FOUND THEN PERFORM okn_fail('That backup does not exist.'); END IF;
            IF p_actor IS NULL AND v.type <> 'automatic' THEN
                PERFORM okn_fail('The schedule removes only automatic backups.');
            END IF;
            IF v.status = 'completed' AND NOT EXISTS (
                SELECT 1 FROM backups b WHERE b.status = 'completed' AND (b.started_at, b.id) > (v.started_at, v.id)) THEN
                PERFORM okn_fail(format('%s is the newest good backup and cannot be deleted.', v.file_name));
            END IF;
            DELETE FROM backups WHERE id = p_id;
        END $$;

        -- The daily automatic backup: on or off, when, how many to keep, where, and the USB copy.
        -- Turned off, the time and number to keep stay as they were.
        CREATE OR REPLACE PROCEDURE backup_schedule_save(p_actor bigint, p_enabled boolean, p_run_at time, p_keep integer,
            p_location text, p_copy_to_usb boolean, p_usb_location text)
        {{definer}} AS $$
        DECLARE
            v_old backup_schedule;
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            SELECT * INTO v_old FROM backup_schedule WHERE id = 1 FOR UPDATE;
            IF coalesce(p_enabled, false) AND p_run_at IS NULL THEN PERFORM okn_fail('Choose the time of the daily backup.', 'time'); END IF;
            IF coalesce(p_enabled, false) AND (p_keep IS NULL OR p_keep NOT BETWEEN 3 AND 90) THEN
                PERFORM okn_fail('Keep between 3 and 90 backups.', 'keep');
            END IF;
            IF okn_blank(p_location) IS NULL THEN PERFORM okn_fail('Enter the backup folder.', 'location'); END IF;
            IF coalesce(p_copy_to_usb, false) AND okn_blank(p_usb_location) IS NULL THEN
                PERFORM okn_fail('Enter the USB drive folder, or turn off the USB copy.', 'usb_location');
            END IF;
            INSERT INTO backup_schedule (id, enabled, run_at, keep, location, copy_to_usb, usb_location, updated_by, updated_at)
            VALUES (1, coalesce(p_enabled, false), coalesce(p_run_at, v_old.run_at, '19:00'), coalesce(p_keep, v_old.keep, 14),
                    left(btrim(p_location), 255), coalesce(p_copy_to_usb, false),
                    coalesce(left(okn_blank(p_usb_location), 255), v_old.usb_location), p_actor, now())
            ON CONFLICT (id) DO UPDATE SET enabled = EXCLUDED.enabled, run_at = EXCLUDED.run_at, keep = EXCLUDED.keep,
                location = EXCLUDED.location, copy_to_usb = EXCLUDED.copy_to_usb, usb_location = EXCLUDED.usb_location,
                updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
        END $$;

        -- One restore, finished or failed. No backup id: an uploaded file.
        CREATE OR REPLACE PROCEDURE backup_restore_add(p_actor bigint, p_backup_id bigint, p_file_name text, p_backup_taken_at timestamp,
            p_safety_backup_id bigint, p_reason text, p_status text, p_error text, p_started_at timestamp, p_finished_at timestamp)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            IF okn_blank(p_file_name) IS NULL THEN PERFORM okn_fail('A restore needs the file it restored.'); END IF;
            IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
            IF p_status IS NULL OR p_status NOT IN ('completed', 'failed') THEN
                PERFORM okn_fail(format('Unknown restore status "%s".', p_status));
            END IF;
            IF p_status = 'failed' AND okn_blank(p_error) IS NULL THEN PERFORM okn_fail('A failed restore needs the reason it failed.'); END IF;
            IF p_finished_at IS NOT NULL AND p_finished_at < p_started_at THEN PERFORM okn_fail('A restore cannot end before it starts.'); END IF;
            INSERT INTO backup_restores (backup_id, file_name, backup_taken_at, safety_backup_id, reason, status, error,
                                         started_at, finished_at, restored_by)
            VALUES ((SELECT id FROM backups WHERE id = p_backup_id), left(btrim(p_file_name), 120), p_backup_taken_at,
                    (SELECT id FROM backups WHERE id = p_safety_backup_id), left(btrim(p_reason), 500), p_status,
                    CASE WHEN p_status = 'failed' THEN left(btrim(p_error), 500) END, p_started_at, p_finished_at, p_actor);
        END $$;

        -- After a restore the database holds the backup history and audit trail of the day the copy was made. This
        -- puts back the backup history as it was just before the restore (rows as read then), so the newer backup
        -- files stay listed, and adds back the audit entries written after the copy: what happened still happened.
        CREATE OR REPLACE PROCEDURE backup_history_keep(p_actor bigint, p_backups jsonb, p_restores jsonb, p_audit jsonb)
        {{definer}} AS $$
        BEGIN
            PERFORM okn_actor(p_actor, 'owner');
            IF jsonb_typeof(p_backups) <> 'array' OR jsonb_typeof(p_restores) <> 'array' OR jsonb_typeof(p_audit) <> 'array' THEN
                PERFORM okn_fail('The backup history and audit trail must be lists.');
            END IF;
            DELETE FROM backup_restores;
            DELETE FROM backups;
            INSERT INTO backups SELECT * FROM jsonb_populate_recordset(NULL::backups, p_backups);
            INSERT INTO backup_restores SELECT * FROM jsonb_populate_recordset(NULL::backup_restores, p_restores);
            PERFORM setval(pg_get_serial_sequence('backups', 'id'), coalesce((SELECT max(id) FROM backups), 0) + 1, false);
            PERFORM setval(pg_get_serial_sequence('backup_restores', 'id'), coalesce((SELECT max(id) FROM backup_restores), 0) + 1, false);
            INSERT INTO audit_logs
            SELECT * FROM jsonb_populate_recordset(NULL::audit_logs, p_audit) a
            WHERE a.id > (SELECT coalesce(max(id), 0) FROM audit_logs)
            ORDER BY a.id;
            PERFORM setval(pg_get_serial_sequence('audit_logs', 'id'), coalesce((SELECT max(id) FROM audit_logs), 0) + 1, false);
        END $$;
        SQL;
};
