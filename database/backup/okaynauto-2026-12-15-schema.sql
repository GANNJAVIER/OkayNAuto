--
-- PostgreSQL database dump
--

\restrict QkibNlGW1Fclo3eRljC9bzaT7BxLSHf2YVCn8bVHbawFzf28IbxhadOa5nBBqDW


SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: audit_direct_change(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.audit_direct_change() RETURNS trigger
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_old jsonb := CASE WHEN TG_OP <> 'INSERT' THEN to_jsonb(OLD) END;
    v_new jsonb := CASE WHEN TG_OP <> 'DELETE' THEN to_jsonb(NEW) END;
    v_row jsonb := COALESCE(v_new, v_old);
    v_changes jsonb := '[]';
    v_key text;
    v_app text := NULLIF(current_setting('application_name', true), '');
BEGIN
    -- The website writes its own, fuller audit entries; seeders and the
    -- data generator mark their session as maintenance.
    IF session_user = 'okaynauto_web' OR current_setting('okaynauto.maintenance', true) = 'on' THEN
        RETURN NULL;
    END IF;

    FOR v_key IN SELECT jsonb_object_keys(v_row) LOOP
        CONTINUE WHEN v_key IN ('updated_at', 'password', 'remember_token');
        IF (v_old -> v_key) IS DISTINCT FROM (v_new -> v_key) THEN
            v_changes := v_changes || jsonb_build_array(jsonb_build_object(
                'field', v_key, 'old', v_old ->> v_key, 'new', v_new ->> v_key));
        END IF;
    END LOOP;
    IF TG_OP = 'UPDATE' AND jsonb_array_length(v_changes) = 0 THEN
        RETURN NULL;
    END IF;

    INSERT INTO audit_logs (at, user_id, module, event, action, reference, description, changes, ip, device)
    VALUES (
        now(), NULL, 'Database', 'security',
        CASE TG_OP WHEN 'INSERT' THEN 'Added' WHEN 'UPDATE' THEN 'Changed' ELSE 'Deleted' END
            || ' ' || TG_TABLE_NAME || ' directly in the database',
        left(TG_TABLE_NAME || ' ' || COALESCE('#' || (v_row ->> 'id'), v_row ->> 'section',
            (v_row ->> 'role') || '/' || (v_row ->> 'permission'), ''), 80),
        format('%s on %s by database login %s%s, not through the website.', TG_OP, TG_TABLE_NAME, session_user,
            COALESCE(' (' || v_app || ')', '')),
        v_changes,
        host(inet_client_addr()),
        left(COALESCE(v_app, 'Database client'), 80)
    );
    RETURN NULL;
END $$;


ALTER FUNCTION public.audit_direct_change() OWNER TO okaynauto;

--
-- Name: audit_log_add(bigint, text, text, text, text, text, jsonb, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.audit_log_add(IN p_user_id bigint, IN p_module text, IN p_event text, IN p_action text, IN p_reference text DEFAULT NULL::text, IN p_description text DEFAULT NULL::text, IN p_changes jsonb DEFAULT NULL::jsonb, IN p_reason text DEFAULT NULL::text, IN p_ip text DEFAULT NULL::text, IN p_device text DEFAULT NULL::text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    IF okn_blank(p_module) IS NULL OR okn_blank(p_action) IS NULL THEN
        PERFORM okn_fail('An audit entry needs a module and an action.');
    END IF;
    IF p_event NOT IN ('created', 'updated', 'voided', 'approved', 'rejected', 'security', 'system') THEN
        PERFORM okn_fail(format('Unknown audit event "%s".', p_event));
    END IF;
    IF p_changes IS NOT NULL AND jsonb_typeof(p_changes) <> 'array' THEN
        PERFORM okn_fail('The changes of an audit entry must be a list.');
    END IF;
    INSERT INTO audit_logs (at, user_id, module, event, action, reference, description, changes, reason, ip, device)
    VALUES (now(), p_user_id, left(p_module, 40), p_event, left(p_action, 120), left(p_reference, 80), p_description,
            nullif(p_changes, '[]'::jsonb), left(p_reason, 500), left(p_ip, 45), left(p_device, 80));
END $$;


ALTER PROCEDURE public.audit_log_add(IN p_user_id bigint, IN p_module text, IN p_event text, IN p_action text, IN p_reference text, IN p_description text, IN p_changes jsonb, IN p_reason text, IN p_ip text, IN p_device text) OWNER TO okaynauto;

--
-- Name: audit_logs_read_only(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.audit_logs_read_only() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
    BEGIN
        RAISE EXCEPTION 'The audit trail cannot be changed or deleted.';
    END;
    $$;


ALTER FUNCTION public.audit_logs_read_only() OWNER TO okaynauto;

--
-- Name: backup_add(bigint, text, text, text, text, bigint, timestamp without time zone, timestamp without time zone, timestamp without time zone, text, text, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.backup_add(IN p_actor bigint, IN p_file_name text, IN p_folder text, IN p_type text, IN p_status text, IN p_size_bytes bigint, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone, IN p_usb_copied_at timestamp without time zone, IN p_error text, IN p_note text, INOUT p_id bigint DEFAULT NULL::bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $_$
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
END $_$;


ALTER PROCEDURE public.backup_add(IN p_actor bigint, IN p_file_name text, IN p_folder text, IN p_type text, IN p_status text, IN p_size_bytes bigint, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone, IN p_usb_copied_at timestamp without time zone, IN p_error text, IN p_note text, INOUT p_id bigint) OWNER TO okaynauto;

--
-- Name: backup_delete(bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.backup_delete(IN p_actor bigint, IN p_id bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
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


ALTER PROCEDURE public.backup_delete(IN p_actor bigint, IN p_id bigint) OWNER TO okaynauto;

--
-- Name: backup_history_keep(bigint, jsonb, jsonb, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.backup_history_keep(IN p_actor bigint, IN p_backups jsonb, IN p_restores jsonb, IN p_audit jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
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


ALTER PROCEDURE public.backup_history_keep(IN p_actor bigint, IN p_backups jsonb, IN p_restores jsonb, IN p_audit jsonb) OWNER TO okaynauto;

--
-- Name: backup_restore_add(bigint, bigint, text, timestamp without time zone, bigint, text, text, text, timestamp without time zone, timestamp without time zone); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.backup_restore_add(IN p_actor bigint, IN p_backup_id bigint, IN p_file_name text, IN p_backup_taken_at timestamp without time zone, IN p_safety_backup_id bigint, IN p_reason text, IN p_status text, IN p_error text, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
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


ALTER PROCEDURE public.backup_restore_add(IN p_actor bigint, IN p_backup_id bigint, IN p_file_name text, IN p_backup_taken_at timestamp without time zone, IN p_safety_backup_id bigint, IN p_reason text, IN p_status text, IN p_error text, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone) OWNER TO okaynauto;

--
-- Name: backup_schedule_save(bigint, boolean, time without time zone, integer, text, boolean, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.backup_schedule_save(IN p_actor bigint, IN p_enabled boolean, IN p_run_at time without time zone, IN p_keep integer, IN p_location text, IN p_copy_to_usb boolean, IN p_usb_location text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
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


ALTER PROCEDURE public.backup_schedule_save(IN p_actor bigint, IN p_enabled boolean, IN p_run_at time without time zone, IN p_keep integer, IN p_location text, IN p_copy_to_usb boolean, IN p_usb_location text) OWNER TO okaynauto;

--
-- Name: category_add(bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.category_add(IN p_actor bigint, IN p_name text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the category name.', 'name'); END IF;
    BEGIN
        INSERT INTO categories (name, created_by, created_at, updated_at) VALUES (btrim(p_name), p_actor, now(), now());
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('This category already exists.', 'name');
    END;
END $$;


ALTER PROCEDURE public.category_add(IN p_actor bigint, IN p_name text) OWNER TO okaynauto;

--
-- Name: credit_receipts(date); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.credit_receipts(p_cutoff date DEFAULT NULL::date) RETURNS TABLE(id bigint, customer_id bigint, sold_on date, amount numeric, description text)
    LANGUAGE sql STABLE
    AS $$
    SELECT s.id, s.customer_id, s.sold_at::date,
           round(s.subtotal - s.discount - coalesce(r.refunded, 0), 2), t.description
    FROM sales s
    CROSS JOIN LATERAL (
        SELECT string_agg(p.name || ' ×' || i.quantity, ', ' ORDER BY i.id) AS description
        FROM sale_items i JOIN products p ON p.id = i.product_id WHERE i.sale_id = s.id) t
    LEFT JOIN LATERAL (
        SELECT sum(ri.quantity * si.unit_price) AS refunded
        FROM sale_returns sr
        JOIN sale_return_items ri ON ri.sale_return_id = sr.id AND ri.resolution = 'refund'
        JOIN sale_items si ON si.sale_id = sr.sale_id AND si.product_id = ri.product_id
        WHERE sr.sale_id = s.id AND (p_cutoff IS NULL OR sr.returned_at < p_cutoff + 1)) r ON true
    WHERE s.payment_type = 'credit' AND s.cancel_approved IS NOT TRUE
      AND (p_cutoff IS NULL OR s.sold_at < p_cutoff + 1)
    ORDER BY s.sold_at, s.id
$$;


ALTER FUNCTION public.credit_receipts(p_cutoff date) OWNER TO okaynauto;

--
-- Name: customer_add(bigint, text, text, text, text, text, bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.customer_add(IN p_actor bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text, IN p_approved_by bigint, INOUT p_id bigint DEFAULT NULL::bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the customer''s name.', 'name'); END IF;
    IF okn_blank(p_phone) IS NULL THEN PERFORM okn_fail('Enter the phone number.', 'phone'); END IF;
    BEGIN
        INSERT INTO customers (name, contact_person, phone, address, notes, approved_on, approved_by, added_by, created_at, updated_at)
        VALUES (btrim(p_name), okn_blank(p_contact_person), btrim(p_phone), okn_blank(p_address), okn_blank(p_notes),
                current_date, p_approved_by, p_actor, now(), now())
        RETURNING id INTO p_id;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('A customer with this name already exists.', 'name');
    END;
END $$;


ALTER PROCEDURE public.customer_add(IN p_actor bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text, IN p_approved_by bigint, INOUT p_id bigint) OWNER TO okaynauto;

--
-- Name: customer_change(bigint, bigint, text, text, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.customer_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the customer''s name.', 'name'); END IF;
    IF okn_blank(p_phone) IS NULL THEN PERFORM okn_fail('Enter the phone number.', 'phone'); END IF;
    BEGIN
        UPDATE customers SET name = btrim(p_name), contact_person = okn_blank(p_contact_person), phone = btrim(p_phone),
                             address = okn_blank(p_address), notes = okn_blank(p_notes), updated_at = now()
        WHERE id = p_id;
        IF NOT FOUND THEN PERFORM okn_fail('That customer does not exist.'); END IF;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('A customer with this name already exists.', 'name');
    END;
END $$;


ALTER PROCEDURE public.customer_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text) OWNER TO okaynauto;

--
-- Name: customer_credit_exception_allow(bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.customer_credit_exception_allow(IN p_actor bigint, IN p_id bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    UPDATE customers SET credit_exception_at = now(), credit_exception_by = p_actor, updated_at = now() WHERE id = p_id;
    IF NOT FOUND THEN PERFORM okn_fail('That customer does not exist.'); END IF;
END $$;


ALTER PROCEDURE public.customer_credit_exception_allow(IN p_actor bigint, IN p_id bigint) OWNER TO okaynauto;

--
-- Name: customer_payment_add(bigint, bigint, bigint, date, numeric, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.customer_payment_add(IN p_actor bigint, IN p_id bigint, IN p_customer_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_notes text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN PERFORM okn_fail('Choose a customer.', 'customer_id'); END IF;
    PERFORM okn_check_payment(p_amount, p_method, p_reference_no);
    INSERT INTO customer_payments (id, customer_id, paid_on, amount, method, reference_no, notes, received_by, recorded_at)
    VALUES (p_id, p_customer_id, p_paid_on, round(p_amount, 2), p_method,
            CASE WHEN p_method = 'check' THEN btrim(p_reference_no) END, left(okn_blank(p_notes), 500), p_actor, now());
END $$;


ALTER PROCEDURE public.customer_payment_add(IN p_actor bigint, IN p_id bigint, IN p_customer_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_notes text) OWNER TO okaynauto;

--
-- Name: customer_payment_correct(bigint, bigint, numeric, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.customer_payment_correct(IN p_actor bigint, IN p_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_before customer_payments;
    v_reference text := CASE WHEN p_method = 'check' THEN btrim(p_reference_no) END;
BEGIN
    PERFORM okn_actor(p_actor);
    SELECT * INTO v_before FROM customer_payments WHERE id = p_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That payment does not exist.'); END IF;
    IF v_before.status <> 'posted' THEN PERFORM okn_fail('A voided payment cannot be corrected.', 'amount'); END IF;
    PERFORM okn_check_payment(p_amount, p_method, p_reference_no);
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    IF round(p_amount, 2) = v_before.amount AND p_method = v_before.method AND v_reference IS NOT DISTINCT FROM v_before.reference_no THEN
        PERFORM okn_fail('Nothing was changed: enter what the payment should say.', 'amount');
    END IF;
    UPDATE customer_payments SET amount = round(p_amount, 2), method = p_method, reference_no = v_reference WHERE id = p_id;
    INSERT INTO customer_payment_corrections (customer_payment_id, old_amount, old_method, old_reference_no,
                                              new_amount, new_method, new_reference_no, reason, corrected_by, corrected_at)
    VALUES (p_id, v_before.amount, v_before.method, v_before.reference_no, round(p_amount, 2), p_method, v_reference,
            left(btrim(p_reason), 255), p_actor, now());
END $$;


ALTER PROCEDURE public.customer_payment_correct(IN p_actor bigint, IN p_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) OWNER TO okaynauto;

--
-- Name: customer_payment_void(bigint, bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.customer_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    UPDATE customer_payments SET status = 'voided', voided_at = now(), voided_by = p_actor, void_reason = left(btrim(p_reason), 255)
    WHERE id = p_id AND status = 'posted';
    IF NOT FOUND THEN PERFORM okn_fail('Only a posted payment can be voided.', 'reason'); END IF;
END $$;


ALTER PROCEDURE public.customer_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) OWNER TO okaynauto;

--
-- Name: customer_refund_add(bigint, bigint, numeric, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.customer_refund_add(IN p_actor bigint, IN p_customer_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN PERFORM okn_fail('That customer does not exist.'); END IF;
    PERFORM okn_check_payment(p_amount, p_method, p_reference_no);
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    INSERT INTO customer_refunds (customer_id, refunded_on, amount, method, reference_no, reason, refunded_by, created_at)
    VALUES (p_customer_id, current_date, round(p_amount, 2), p_method, CASE WHEN p_method = 'check' THEN btrim(p_reference_no) END,
            left(btrim(p_reason), 255), p_actor, now());
END $$;


ALTER PROCEDURE public.customer_refund_add(IN p_actor bigint, IN p_customer_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) OWNER TO okaynauto;

--
-- Name: delivery_add(bigint, bigint, bigint, timestamp without time zone, text, jsonb, text, date, numeric, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.delivery_add(IN p_actor bigint, IN p_id bigint, IN p_order_id bigint, IN p_received_at timestamp without time zone, IN p_notes text, IN p_lines jsonb, IN p_invoice text, IN p_invoice_date date, IN p_invoice_amount numeric, IN p_adjustment_note text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_order purchase_orders;
    v_bad record;
BEGIN
    PERFORM okn_actor(p_actor);
    SELECT * INTO v_order FROM purchase_orders WHERE id = p_order_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That purchase order does not exist.'); END IF;
    IF v_order.cancelled_at IS NOT NULL THEN PERFORM okn_fail('This purchase order was cancelled: it is not waiting for a delivery.', 'lines'); END IF;
    IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Enter what arrived.', 'lines'); END IF;
    IF okn_blank(p_invoice) IS NULL THEN PERFORM okn_fail('Enter the supplier''s invoice number.', 'invoice'); END IF;
    IF p_invoice_amount IS NULL OR p_invoice_amount < 0 THEN PERFORM okn_fail('Enter the invoice total.', 'invoice_total'); END IF;

    SELECT l.product_id, coalesce(o.quantity, 0) - coalesce(got.qty, 0) AS still, l.accepted, l.rejected, l.reject_reason, l.unit_cost
    INTO v_bad
    FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, accepted integer, rejected integer, reject_reason text, unit_cost numeric)
    LEFT JOIN purchase_order_lines o ON o.purchase_order_id = p_order_id AND o.product_id = l.product_id
    LEFT JOIN LATERAL (SELECT sum(dl.accepted + dl.rejected) AS qty FROM delivery_lines dl JOIN deliveries d ON d.id = dl.delivery_id
                       WHERE d.purchase_order_id = p_order_id AND dl.product_id = l.product_id) got ON true
    WHERE o.id IS NULL OR l.accepted < 0 OR l.rejected < 0 OR l.accepted + l.rejected < 1
       OR l.accepted + l.rejected > coalesce(o.quantity, 0) - coalesce(got.qty, 0)
       OR (l.rejected > 0 AND l.reject_reason NOT IN ('damaged', 'wrong_item', 'expired'))
       OR l.unit_cost IS NULL OR l.unit_cost < 0
    LIMIT 1;
    IF FOUND THEN
        PERFORM okn_fail(CASE WHEN v_bad.still IS NULL OR v_bad.still <= 0 AND v_bad.accepted + v_bad.rejected > 0
                              THEN 'A product arrived that is not still to come on this order.'
                              WHEN v_bad.accepted + v_bad.rejected > v_bad.still THEN format('Only %s still to come.', v_bad.still)
                              WHEN v_bad.rejected > 0 AND v_bad.reject_reason NOT IN ('damaged', 'wrong_item', 'expired') THEN 'Say why items were rejected.'
                              ELSE 'Every line needs an accepted or rejected quantity and a cost.' END,
                         format('lines.%s.accepted', v_bad.product_id));
    END IF;

    INSERT INTO deliveries (id, purchase_order_id, received_at, received_by, notes)
    VALUES (p_id, p_order_id, p_received_at, p_actor, left(okn_blank(p_notes), 500));
    INSERT INTO delivery_lines (delivery_id, product_id, accepted, rejected, reject_reason, unit_cost)
    SELECT p_id, l.product_id, l.accepted, l.rejected, CASE WHEN l.rejected > 0 THEN l.reject_reason END, round(l.unit_cost, 2)
    FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, accepted integer, rejected integer, reject_reason text, unit_cost numeric)) WITH ORDINALITY AS l(product_id, accepted, rejected, reject_reason, unit_cost, n)
    ORDER BY n;
    INSERT INTO supplier_invoices (delivery_id, supplier_id, invoice, invoice_date, amount, adjustment_note)
    VALUES (p_id, v_order.supplier_id, btrim(p_invoice), p_invoice_date, round(p_invoice_amount, 2), left(okn_blank(p_adjustment_note), 120));
END $$;


ALTER PROCEDURE public.delivery_add(IN p_actor bigint, IN p_id bigint, IN p_order_id bigint, IN p_received_at timestamp without time zone, IN p_notes text, IN p_lines jsonb, IN p_invoice text, IN p_invoice_date date, IN p_invoice_amount numeric, IN p_adjustment_note text) OWNER TO okaynauto;

--
-- Name: delivery_guard(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.delivery_guard() RETURNS trigger
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    IF NEW.received_at > now() + interval '5 minutes' THEN
        RAISE EXCEPTION 'A delivery cannot be received in the future (%).', NEW.received_at
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END $$;


ALTER FUNCTION public.delivery_guard() OWNER TO okaynauto;

--
-- Name: document_number_next(text, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.document_number_next(IN p_prefix text, INOUT p_number bigint DEFAULT NULL::bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $_$
BEGIN
    IF p_prefix IS NULL OR p_prefix !~ '^[A-Z]{2,4}$' THEN
        PERFORM okn_fail(format('Unknown document type "%s".', p_prefix));
    END IF;
    INSERT INTO document_sequences (prefix, last_number) VALUES (p_prefix, 1)
    ON CONFLICT (prefix) DO UPDATE SET last_number = document_sequences.last_number + 1
    RETURNING last_number INTO p_number;
END $_$;


ALTER PROCEDURE public.document_number_next(IN p_prefix text, INOUT p_number bigint) OWNER TO okaynauto;

--
-- Name: generate_sales_history(integer, date, timestamp without time zone, date, date, double precision); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.generate_sales_history(IN p_total integer DEFAULT 1000000, IN p_from date DEFAULT '2024-01-01'::date, IN p_until timestamp without time zone DEFAULT LOCALTIMESTAMP, IN p_credit_until date DEFAULT '2026-07-01'::date, IN p_ledger_from date DEFAULT '2026-12-01'::date, IN p_seed double precision DEFAULT 0.42)
    LANGUAGE plpgsql
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    c_first constant bigint := 1000001;
    v_until timestamp := least(p_until, localtimestamp - interval '5 minutes');
    v_span integer;
    v_customers bigint[];
    v_cashiers bigint[];
    v_billing bigint[];
BEGIN
    IF p_total < 1 OR p_from > v_until::date THEN
        RAISE EXCEPTION 'Nothing to generate: % receipts from % to %.', p_total, p_from, v_until;
    END IF;
    IF EXISTS (SELECT 1 FROM sales WHERE id >= c_first) THEN
        RAISE EXCEPTION 'The sales history is already there (SR-1000001 exists). Run CALL remove_sales_history() first.';
    END IF;

    SELECT array_agg(id ORDER BY id) INTO v_customers FROM customers;
    -- Cashiers ring up most sales; the owner covers the counter now and then.
    SELECT array_agg(id ORDER BY id) INTO v_cashiers FROM users WHERE role = 'cashier';
    v_cashiers := v_cashiers || v_cashiers || v_cashiers || (SELECT array_agg(id) FROM users WHERE role = 'owner');
    SELECT array_agg(id ORDER BY id) INTO v_billing FROM users WHERE role IN ('owner', 'inventory_billing');
    IF v_customers IS NULL OR v_cashiers IS NULL OR NOT EXISTS (SELECT 1 FROM products) THEN
        RAISE EXCEPTION 'Seed the customers, users and products first.';
    END IF;

    PERFORM setseed(p_seed);
    v_span := greatest(1, v_until::date - p_from);

    -- 1. How many receipts each day ------------------------------------
    CREATE TEMP TABLE gen_days ON COMMIT DROP AS
    SELECT d::date AS day,
           CASE WHEN to_char(d, 'MM-DD') IN ('01-01', '12-25') THEN 0 ELSE 1 END
           * CASE extract(isodow FROM d) WHEN 6 THEN 1.35 WHEN 7 THEN 0.55 ELSE 1.0 END
           * CASE extract(month FROM d) WHEN 12 THEN 1.25 WHEN 1 THEN 0.90 WHEN 6 THEN 1.10
                                        WHEN 7 THEN 1.15 WHEN 8 THEN 1.15 WHEN 9 THEN 1.10 ELSE 1.0 END
           * (1 + 0.15 * (d::date - p_from) / v_span)
           -- Today only counts the hours already open.
           * CASE WHEN d::date = v_until::date
                  THEN least(1, greatest(0, extract(epoch FROM v_until - (d::date + time '07:00'))
                                                 / CASE extract(isodow FROM d) WHEN 7 THEN 18000 ELSE 28800 END))
                  ELSE 1 END AS weight
    FROM generate_series(p_from, v_until::date, interval '1 day') AS d;

    CREATE TEMP TABLE gen_counts ON COMMIT DROP AS
    SELECT day, floor(share)::integer AS n, share - floor(share) AS rest
    FROM (SELECT day, p_total * weight / sum(weight) OVER () AS share FROM gen_days) s;
    -- Hand out the rounding leftovers so the total is exact.
    UPDATE gen_counts g SET n = n + 1
    FROM (SELECT day FROM gen_counts ORDER BY rest DESC, day
          LIMIT (SELECT p_total - sum(n) FROM gen_counts)) x
    WHERE g.day = x.day;

    -- 2. The receipts, numbered in time order ---------------------------
    CREATE TEMP TABLE gen_sales ON COMMIT DROP AS
    SELECT c_first - 1 + row_number() OVER (ORDER BY ts, r) AS id, ts, r, r_disc, r_tender, r_lines,
           CASE WHEN r < 0.02 AND ts < p_credit_until THEN 'credit' ELSE 'cash' END AS payment_type,
           v_customers[1 + floor(r_customer * array_length(v_customers, 1))::integer] AS customer,
           v_cashiers[1 + floor(r_cashier * array_length(v_cashiers, 1))::integer] AS cashier,
           (ts::date - p_from)::numeric / v_span AS age
    FROM (
        -- Store hours: 7 AM to 3 PM (8 h), Sundays 7 AM to 12 NN (5 h).
        SELECT c.day + make_interval(secs => (7 * 3600 + (least(open_secs, day_secs) - 1) * (random() + random()) / 2)::integer) AS ts,
               random() AS r, random() AS r_customer, random() AS r_cashier, random() AS r_disc, random() AS r_tender,
               random() AS r_lines
        FROM (SELECT day, n, day_secs, CASE WHEN day = v_until::date
                                  THEN greatest(60, extract(epoch FROM v_until - (day + time '07:00')))
                                  ELSE day_secs END AS open_secs
              FROM (SELECT day, n, CASE extract(isodow FROM day) WHEN 7 THEN 18000 ELSE 28800 END AS day_secs
                    FROM gen_counts WHERE n > 0) g) c
        CROSS JOIN LATERAL generate_series(1, c.n)
    ) x;

    -- 3. Their lines: 1 to 3 different products, cheaper items more often.
    CREATE TEMP TABLE gen_products ON COMMIT DROP AS
    SELECT id, cost, markup, 1000 / sqrt(cost) AS weight FROM products;

    CREATE TEMP TABLE gen_items ON COMMIT DROP AS
    SELECT s.id AS sale_id, p.id AS product_id,
           1 + floor(random() ^ 2 * CASE WHEN p.cost < 400 THEN 6 ELSE 2 END)::integer AS quantity,
           round(p.cost * (0.88 + 0.12 * s.age), 2) AS unit_cost, p.markup
    FROM gen_sales s
    CROSS JOIN LATERAL (
        SELECT gp.id, gp.cost, gp.markup FROM gen_products gp
        ORDER BY -ln(1 - random()) / gp.weight     -- weighted pick without repeats
        LIMIT 1 + (s.r_lines < 0.45)::integer + (s.r_lines < 0.15)::integer   -- 1.6 lines on average
    ) p;
    ALTER TABLE gen_items ADD COLUMN unit_price numeric(12, 2);
    UPDATE gen_items SET unit_price = round(round(unit_cost * (100 + markup) / 100, 2) / 5) * 5;

    CREATE TEMP TABLE gen_totals ON COMMIT DROP AS
    SELECT sale_id, sum(quantity) AS item_count, sum(quantity * unit_price) AS subtotal, sum(quantity * unit_cost) AS cost FROM gen_items GROUP BY sale_id;
    ALTER TABLE gen_totals ADD PRIMARY KEY (sale_id);
    ALTER TABLE gen_sales ADD PRIMARY KEY (id);

    -- 4. Save them (the owner's bulk load: per-row triggers off meanwhile) --
    ALTER TABLE sales DISABLE TRIGGER USER;
    ALTER TABLE sale_items DISABLE TRIGGER USER;
    ALTER TABLE customer_payments DISABLE TRIGGER USER;
    ALTER TABLE stock_movements DISABLE TRIGGER stock_movement_apply;

    INSERT INTO sales (id, sold_at, customer_id, payment_type, cashier_id, tendered, discount, discount_reason, discount_approved_by,
                       item_count, subtotal, cost)
    SELECT s.id, s.ts,
           CASE WHEN s.payment_type = 'credit' THEN s.customer END,
           s.payment_type, s.cashier,
           CASE WHEN s.payment_type = 'credit' THEN NULL
                WHEN s.r_tender < 0.35 THEN t.subtotal - t.discount
                WHEN s.r_tender < 0.85 THEN ceil((t.subtotal - t.discount) / 100) * 100
                ELSE ceil((t.subtotal - t.discount) / 500) * 500 + 500 END,
           t.discount,
           CASE WHEN t.discount > 0 THEN (ARRAY['Suki discount', 'Bulk purchase', 'Price match with nearby store'])[1 + floor(s.r_disc * 100)::integer % 3] END,
           CASE WHEN t.discount > 0 THEN v_billing[1] END,
           t.item_count, t.subtotal, t.cost
    FROM gen_sales s
    JOIN (SELECT g.sale_id, g.item_count, g.subtotal, g.cost, CASE WHEN gs.payment_type = 'cash' AND gs.r_disc < 0.03 THEN round(g.subtotal * 0.05) ELSE 0 END AS discount
          FROM gen_totals g JOIN gen_sales gs ON gs.id = g.sale_id) t ON t.sale_id = s.id
    ORDER BY s.id;

    INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, unit_cost, released)
    SELECT sale_id, product_id, quantity, unit_price, unit_cost, quantity FROM gen_items ORDER BY sale_id, product_id;

    -- Each customer's credit sales of a month, paid 5 to 25 days after the month ends.
    INSERT INTO customer_payments (id, customer_id, paid_on, amount, method, reference_no, notes, received_by, recorded_at)
    SELECT c_first - 1 + row_number() OVER (ORDER BY paid_on, customer_id), customer_id, paid_on, amount,
           CASE WHEN r < 0.6 THEN 'check' ELSE 'cash' END,
           CASE WHEN r < 0.6 THEN (ARRAY['BPI', 'BDO', 'Metrobank', 'Landbank'])[1 + floor(r * 100)::integer % 4]
                                  || ' ' || lpad((floor(r * 9999999))::integer::text, 7, '0') END,
           'Payment for ' || to_char(month, 'FMMonth YYYY'),
           v_billing[1 + floor(r * array_length(v_billing, 1))::integer], paid_on + time '07:30'
               + make_interval(mins => floor(r * CASE extract(isodow FROM paid_on) WHEN 7 THEN 270 ELSE 450 END)::integer)
    FROM (
        SELECT customer_id, month, amount, r,
               least((month + interval '1 month' + make_interval(days => 4 + floor(r * 21)::integer))::date, v_until::date) AS paid_on
        FROM (
            SELECT s.customer AS customer_id, date_trunc('month', s.ts)::date AS month, sum(t.subtotal) AS amount, random() AS r
            FROM gen_sales s JOIN gen_totals t ON t.sale_id = s.id
            WHERE s.payment_type = 'credit'
            GROUP BY s.customer, date_trunc('month', s.ts)
        ) m
    ) p;

    -- Receipts inside the stock ledger get their stock movements (history: stock now is already counted).
    INSERT INTO stock_movements (product_id, at, type, source, reference, quantity, unit_cost, user_id)
    SELECT i.product_id, s.ts, 'stock_out', 'Sale', 'SR-' || s.id, -i.quantity, i.unit_cost, s.cashier
    FROM gen_items i JOIN gen_sales s ON s.id = i.sale_id
    WHERE s.ts >= p_ledger_from
    ORDER BY s.ts, i.sale_id, i.product_id;

    ALTER TABLE sales ENABLE TRIGGER USER;
    ALTER TABLE sale_items ENABLE TRIGGER USER;
    ALTER TABLE customer_payments ENABLE TRIGGER USER;
    ALTER TABLE stock_movements ENABLE TRIGGER stock_movement_apply;

    ANALYZE sales;
    ANALYZE sale_items;
    ANALYZE customer_payments;
    ANALYZE stock_movements;

    RAISE NOTICE 'Generated % receipts (% lines) from % to %.', p_total, (SELECT count(*) FROM gen_items), p_from, v_until;
END $$;


ALTER PROCEDURE public.generate_sales_history(IN p_total integer, IN p_from date, IN p_until timestamp without time zone, IN p_credit_until date, IN p_ledger_from date, IN p_seed double precision) OWNER TO okaynauto;

--
-- Name: okn_actor(bigint, text); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_actor(p_user_id bigint, p_role text DEFAULT NULL::text) RETURNS bigint
    LANGUAGE plpgsql STABLE
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_role text;
BEGIN
    SELECT role INTO v_role FROM users WHERE id = p_user_id AND status = 'active';
    IF NOT FOUND THEN
        PERFORM okn_fail('Your account is not active: sign in again.');
    END IF;
    IF p_role IS NOT NULL AND v_role <> p_role THEN
        PERFORM okn_fail('Only the owner can do this.');
    END IF;
    RETURN p_user_id;
END $$;


ALTER FUNCTION public.okn_actor(p_user_id bigint, p_role text) OWNER TO okaynauto;

--
-- Name: okn_blank(text); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_blank(p_value text) RETURNS text
    LANGUAGE sql IMMUTABLE
    AS $$ SELECT nullif(btrim(p_value), '') $$;


ALTER FUNCTION public.okn_blank(p_value text) OWNER TO okaynauto;

--
-- Name: okn_check_payment(numeric, text, text); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_check_payment(p_amount numeric, p_method text, p_reference_no text) RETURNS void
    LANGUAGE plpgsql IMMUTABLE
    AS $$
    BEGIN
        IF p_amount IS NULL OR p_amount <= 0 THEN PERFORM okn_fail('Enter an amount above zero.', 'amount'); END IF;
        IF p_method NOT IN ('cash', 'check') THEN PERFORM okn_fail('Choose cash or check.', 'method'); END IF;
        IF p_method = 'check' AND okn_blank(p_reference_no) IS NULL THEN PERFORM okn_fail('Enter the check number.', 'reference_no'); END IF;
        IF p_method = 'cash' AND okn_blank(p_reference_no) IS NOT NULL THEN
            PERFORM okn_fail('A cash payment has no check number. Clear it, or choose Check.', 'reference_no');
        END IF;
    END $$;


ALTER FUNCTION public.okn_check_payment(p_amount numeric, p_method text, p_reference_no text) OWNER TO okaynauto;

--
-- Name: okn_check_product(text, text, bigint, text, numeric, integer, numeric, jsonb); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_check_product(p_sku text, p_name text, p_category_id bigint, p_unit text, p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb) RETURNS void
    LANGUAGE plpgsql STABLE
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    IF okn_blank(p_sku) IS NULL THEN PERFORM okn_fail('Enter the SKU.', 'sku'); END IF;
    IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the product name.', 'name'); END IF;
    IF okn_blank(p_unit) IS NULL THEN PERFORM okn_fail('Enter the unit.', 'unit'); END IF;
    IF NOT EXISTS (SELECT 1 FROM categories WHERE id = p_category_id) THEN PERFORM okn_fail('Choose a category.', 'category'); END IF;
    IF p_cost IS NULL OR p_cost < 0 THEN PERFORM okn_fail('The cost cannot be negative.', 'cost'); END IF;
    IF p_markup IS NULL OR p_markup < 0 OR p_markup > 1000 THEN PERFORM okn_fail('The markup must be from 0 to 1000%.', 'markup'); END IF;
    IF p_price IS NULL OR p_price < p_cost THEN PERFORM okn_fail('The selling price cannot be below the cost.', 'markup'); END IF;
    IF EXISTS (SELECT 1 FROM jsonb_to_recordset(coalesce(p_conversions, '[]')) AS c(unit text, quantity integer)
               WHERE okn_blank(c.unit) IS NULL OR c.quantity IS NULL OR c.quantity < 2) THEN
        PERFORM okn_fail('Every pack needs a unit and a quantity of at least 2.', 'conversions');
    END IF;
END $$;


ALTER FUNCTION public.okn_check_product(p_sku text, p_name text, p_category_id bigint, p_unit text, p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb) OWNER TO okaynauto;

--
-- Name: okn_check_supplier(text, text, text, jsonb); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_check_supplier(p_name text, p_payment_term text, p_phone text, p_agents jsonb) RETURNS void
    LANGUAGE plpgsql IMMUTABLE
    AS $$
BEGIN
    IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the supplier name.', 'name'); END IF;
    IF p_payment_term NOT IN ('net30', 'net60', 'net90', 'net120') THEN PERFORM okn_fail('Choose the payment terms.', 'payment_term'); END IF;
    IF okn_blank(p_phone) IS NULL THEN PERFORM okn_fail('Enter the phone number.', 'phone'); END IF;
    IF (SELECT count(*) FROM jsonb_to_recordset(coalesce(p_agents, '[]')) AS a(is_primary boolean) WHERE a.is_primary) > 1 THEN
        PERFORM okn_fail('Only one agent can be the primary contact.', 'agents');
    END IF;
    IF EXISTS (SELECT 1 FROM jsonb_to_recordset(coalesce(p_agents, '[]')) AS a(name text) WHERE okn_blank(a.name) IS NULL) THEN
        PERFORM okn_fail('Every agent needs a name.', 'agents');
    END IF;
END $$;


ALTER FUNCTION public.okn_check_supplier(p_name text, p_payment_term text, p_phone text, p_agents jsonb) OWNER TO okaynauto;

--
-- Name: okn_fail(text, text); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_fail(p_message text, p_field text DEFAULT NULL::text) RETURNS void
    LANGUAGE plpgsql
    AS $$
BEGIN
    RAISE EXCEPTION USING ERRCODE = 'OKN01', MESSAGE = p_message, HINT = coalesce(p_field, '');
END $$;


ALTER FUNCTION public.okn_fail(p_message text, p_field text) OWNER TO okaynauto;

--
-- Name: okn_money(numeric); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_money(p_amount numeric) RETURNS text
    LANGUAGE sql IMMUTABLE
    AS $$ SELECT '₱' || to_char(coalesce(p_amount, 0), 'FM999,999,999,990.00') $$;


ALTER FUNCTION public.okn_money(p_amount numeric) OWNER TO okaynauto;

--
-- Name: okn_password_hash(text); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_password_hash(p_hash text) RETURNS text
    LANGUAGE plpgsql IMMUTABLE
    AS $_$
BEGIN
    IF p_hash IS NULL OR p_hash !~ '^\$(2[aby]|argon2i|argon2id)\$' THEN
        PERFORM okn_fail('A password must be stored hashed.', 'password');
    END IF;
    RETURN p_hash;
END $_$;


ALTER FUNCTION public.okn_password_hash(p_hash text) OWNER TO okaynauto;

--
-- Name: okn_save_agents(bigint, jsonb); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.okn_save_agents(p_supplier_id bigint, p_agents jsonb) RETURNS void
    LANGUAGE sql
    SET search_path TO 'public', 'pg_temp'
    AS $$
    DELETE FROM supplier_agents WHERE supplier_id = p_supplier_id;
    INSERT INTO supplier_agents (supplier_id, name, role, phone, messenger, is_primary, position)
    SELECT p_supplier_id, btrim(a.name), okn_blank(a.role), okn_blank(a.phone), okn_blank(a.messenger),
           coalesce(a.is_primary, false), (a.n - 1)::smallint
    FROM ROWS FROM (jsonb_to_recordset(coalesce(p_agents, '[]')) AS (name text, role text, phone text, messenger text, is_primary boolean)) WITH ORDINALITY AS a(name, role, phone, messenger, is_primary, n)
    ORDER BY a.n;
$$;


ALTER FUNCTION public.okn_save_agents(p_supplier_id bigint, p_agents jsonb) OWNER TO okaynauto;

--
-- Name: payment_guard(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.payment_guard() RETURNS trigger
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    IF TG_OP = 'UPDATE' AND OLD.status = 'voided' THEN
        RAISE EXCEPTION 'Payment %-% is voided and cannot be changed.', TG_ARGV[0], lpad(OLD.id::text, greatest(4, length(OLD.id::text)), '0')
            USING ERRCODE = 'check_violation';
    END IF;
    IF NEW.paid_on > current_date THEN
        RAISE EXCEPTION 'The payment date (%) cannot be in the future.', NEW.paid_on
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END $$;


ALTER FUNCTION public.payment_guard() OWNER TO okaynauto;

--
-- Name: pending_and_cancellations(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.pending_and_cancellations() RETURNS TABLE(pending_sales bigint, pending_items bigint, cancel_requests bigint)
    LANGUAGE sql STABLE
    AS $$
    -- The sale is checked per pending line (a subquery on its primary key): the
    -- planner cannot estimate released < quantity and would scan every sale.
    SELECT count(DISTINCT p.sale_id), coalesce(sum(p.quantity - p.released), 0),
           (SELECT count(*) FROM sales s WHERE s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
    FROM sale_items p
    WHERE p.released < p.quantity
      AND (SELECT s.cancel_approved IS NOT TRUE AND NOT (s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
           FROM sales s WHERE s.id = p.sale_id)
$$;


ALTER FUNCTION public.pending_and_cancellations() OWNER TO okaynauto;

--
-- Name: product_add(bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.product_add(IN p_actor bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, INOUT p_id bigint DEFAULT NULL::bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    PERFORM okn_check_product(p_sku, p_name, p_category_id, p_unit, p_cost, p_markup, p_price, p_conversions);
    IF p_low_stock_level IS NULL OR p_low_stock_level < 0 OR p_low_stock_level > 100000 THEN
        PERFORM okn_fail('The low-stock level must be from 0 to 100,000.', 'low_stock_level');
    END IF;
    BEGIN
        INSERT INTO products (sku, name, category_id, brand, unit, cost, markup, stock, low_stock_level,
                              created_by, updated_by, created_at, updated_at)
        VALUES (btrim(p_sku), btrim(p_name), p_category_id, okn_blank(p_brand), btrim(p_unit), round(p_cost, 2), p_markup, 0,
                p_low_stock_level, p_actor, p_actor, now(), now())
        RETURNING id INTO p_id;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('Another product already uses this SKU.', 'sku');
    END;
    INSERT INTO product_conversions (product_id, unit, quantity)
    SELECT p_id, btrim(c.unit), c.quantity FROM ROWS FROM (jsonb_to_recordset(coalesce(p_conversions, '[]')) AS (unit text, quantity integer)) WITH ORDINALITY AS c(unit, quantity, n) ORDER BY n;
    INSERT INTO product_prices (product_id, at, change, note, cost, markup, price, user_id)
    VALUES (p_id, now(), 'Product added', NULL, round(p_cost, 2), p_markup, p_price, p_actor);
END $$;


ALTER PROCEDURE public.product_add(IN p_actor bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, INOUT p_id bigint) OWNER TO okaynauto;

--
-- Name: product_change(bigint, bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.product_change(IN p_actor bigint, IN p_id bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, IN p_price_change text DEFAULT NULL::text, IN p_price_note text DEFAULT NULL::text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_stock integer;
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    SELECT stock INTO v_stock FROM products WHERE id = p_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That product does not exist.'); END IF;
    PERFORM okn_check_product(p_sku, p_name, p_category_id, p_unit, p_cost, p_markup, p_price, p_conversions);
    IF p_low_stock_level IS NULL OR p_low_stock_level < 0 OR p_low_stock_level > 100000 THEN
        PERFORM okn_fail('The low-stock level must be from 0 to 100,000.', 'low_stock_level');
    END IF;
    BEGIN
        UPDATE products SET sku = btrim(p_sku), name = btrim(p_name), category_id = p_category_id, brand = okn_blank(p_brand),
                            unit = btrim(p_unit), cost = round(p_cost, 2), markup = p_markup,
                            low_stock_level = p_low_stock_level, updated_by = p_actor, updated_at = now()
        WHERE id = p_id;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('Another product already uses this SKU.', 'sku');
    END;
    DELETE FROM product_conversions WHERE product_id = p_id;
    INSERT INTO product_conversions (product_id, unit, quantity)
    SELECT p_id, btrim(c.unit), c.quantity FROM ROWS FROM (jsonb_to_recordset(coalesce(p_conversions, '[]')) AS (unit text, quantity integer)) WITH ORDINALITY AS c(unit, quantity, n) ORDER BY n;
    IF p_price_change IS NOT NULL THEN
        INSERT INTO product_prices (product_id, at, change, note, cost, markup, price, user_id)
        VALUES (p_id, now(), left(p_price_change, 40), left(p_price_note, 255), round(p_cost, 2), p_markup, p_price, p_actor);
    END IF;

    -- A new level can make the product low (or no longer low) without any stock moving.
    IF v_stock <= p_low_stock_level THEN
        INSERT INTO stock_alerts (product_id, stock_movement_id, stock, low_stock_level, raised_at)
        VALUES (p_id, NULL, v_stock, p_low_stock_level, now())
        ON CONFLICT (product_id) WHERE resolved_at IS NULL DO NOTHING;
    ELSE
        UPDATE stock_alerts SET resolved_at = now() WHERE product_id = p_id AND resolved_at IS NULL;
    END IF;
END $$;


ALTER PROCEDURE public.product_change(IN p_actor bigint, IN p_id bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, IN p_price_change text, IN p_price_note text) OWNER TO okaynauto;

--
-- Name: product_delivered_cost(bigint, bigint, bigint, numeric, numeric, text, numeric); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.product_delivered_cost(IN p_actor bigint, IN p_delivery_id bigint, IN p_product_id bigint, IN p_cost numeric, IN p_price numeric, IN p_note text, INOUT p_old_cost numeric DEFAULT NULL::numeric)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_markup integer;
BEGIN
    PERFORM okn_actor(p_actor);
    IF NOT EXISTS (SELECT 1 FROM delivery_lines WHERE delivery_id = p_delivery_id AND product_id = p_product_id
                   AND unit_cost = round(p_cost, 2) AND accepted > 0) THEN
        PERFORM okn_fail('A product''s cost changes only with a delivery at that cost.');
    END IF;
    SELECT cost, markup INTO p_old_cost, v_markup FROM products WHERE id = p_product_id FOR UPDATE;
    IF p_price IS NULL OR p_price < p_cost THEN PERFORM okn_fail('The selling price cannot be below the cost.'); END IF;
    IF abs(p_old_cost - p_cost) >= 0.005 THEN
        UPDATE products SET cost = round(p_cost, 2), updated_by = p_actor, updated_at = now() WHERE id = p_product_id;
        INSERT INTO product_prices (product_id, at, change, note, cost, markup, price, user_id)
        VALUES (p_product_id, now(), 'Cost changed', left(p_note, 255), round(p_cost, 2), v_markup, p_price, p_actor);
    END IF;
END $$;


ALTER PROCEDURE public.product_delivered_cost(IN p_actor bigint, IN p_delivery_id bigint, IN p_product_id bigint, IN p_cost numeric, IN p_price numeric, IN p_note text, INOUT p_old_cost numeric) OWNER TO okaynauto;

--
-- Name: purchase_order_add(bigint, bigint, bigint, date, text, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.purchase_order_add(IN p_actor bigint, IN p_id bigint, IN p_supplier_id bigint, IN p_expected date, IN p_notes text, IN p_lines jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF NOT EXISTS (SELECT 1 FROM suppliers WHERE id = p_supplier_id AND status = 'active') THEN
        PERFORM okn_fail('Choose an active supplier.', 'supplier_id');
    END IF;
    IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Add at least one product.', 'lines'); END IF;
    IF EXISTS (SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, quantity integer, unit_cost numeric)
               WHERE l.quantity IS NULL OR l.quantity < 1 OR l.unit_cost IS NULL OR l.unit_cost < 0
                  OR NOT EXISTS (SELECT 1 FROM products p WHERE p.id = l.product_id)) THEN
        PERFORM okn_fail('Every line needs a product, a quantity of at least 1 and a cost.', 'lines');
    END IF;
    IF p_expected IS NOT NULL AND p_expected < current_date THEN PERFORM okn_fail('The expected date cannot be in the past.', 'expected'); END IF;
    INSERT INTO purchase_orders (id, supplier_id, date, ordered_at, expected, notes, ordered_by)
    VALUES (p_id, p_supplier_id, current_date, now(), p_expected, left(okn_blank(p_notes), 500), p_actor);
    BEGIN
        INSERT INTO purchase_order_lines (purchase_order_id, product_id, quantity, unit_cost)
        SELECT p_id, l.product_id, l.quantity, round(l.unit_cost, 2)
        FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, quantity integer, unit_cost numeric)) WITH ORDINALITY AS l(product_id, quantity, unit_cost, n) ORDER BY n;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('A product is on the order twice.', 'lines');
    END;
END $$;


ALTER PROCEDURE public.purchase_order_add(IN p_actor bigint, IN p_id bigint, IN p_supplier_id bigint, IN p_expected date, IN p_notes text, IN p_lines jsonb) OWNER TO okaynauto;

--
-- Name: purchase_order_cancel(bigint, bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.purchase_order_cancel(IN p_actor bigint, IN p_id bigint, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_order purchase_orders;
BEGIN
    PERFORM okn_actor(p_actor);
    SELECT * INTO v_order FROM purchase_orders WHERE id = p_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That purchase order does not exist.'); END IF;
    IF v_order.cancelled_at IS NOT NULL THEN PERFORM okn_fail('This purchase order is already cancelled.', 'reason'); END IF;
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    IF NOT EXISTS (
        SELECT 1 FROM purchase_order_lines l
        WHERE l.purchase_order_id = p_id
          AND l.quantity > coalesce((SELECT sum(dl.accepted + dl.rejected) FROM delivery_lines dl JOIN deliveries d ON d.id = dl.delivery_id
                                     WHERE d.purchase_order_id = p_id AND dl.product_id = l.product_id), 0)) THEN
        PERFORM okn_fail('Everything on this order has arrived: there is nothing left to cancel.', 'reason');
    END IF;
    UPDATE purchase_orders SET cancelled_at = now(), cancelled_by = p_actor, cancel_reason = left(btrim(p_reason), 255) WHERE id = p_id;
END $$;


ALTER PROCEDURE public.purchase_order_cancel(IN p_actor bigint, IN p_id bigint, IN p_reason text) OWNER TO okaynauto;

--
-- Name: remove_sales_history(); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.remove_sales_history()
    LANGUAGE plpgsql
    SET search_path TO 'public', 'pg_temp'
    AS $_$
BEGIN
    ALTER TABLE stock_movements DISABLE TRIGGER USER;
    ALTER TABLE sales DISABLE TRIGGER USER;
    ALTER TABLE sale_items DISABLE TRIGGER USER;
    ALTER TABLE customer_payments DISABLE TRIGGER USER;

    DELETE FROM stock_movements WHERE source = 'Sale' AND reference ~ '^SR-[0-9]{7}$';
    DELETE FROM sale_items WHERE sale_id >= 1000001;
    DELETE FROM sales WHERE id >= 1000001;
    DELETE FROM customer_payments WHERE id >= 1000001;

    ALTER TABLE stock_movements ENABLE TRIGGER USER;
    ALTER TABLE sales ENABLE TRIGGER USER;
    ALTER TABLE sale_items ENABLE TRIGGER USER;
    ALTER TABLE customer_payments ENABLE TRIGGER USER;
END $_$;


ALTER PROCEDURE public.remove_sales_history() OWNER TO okaynauto;

--
-- Name: replication_status(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.replication_status() RETURNS TABLE(server_role text, server_address text, standby_name text, standby_address text, state text, sync_state text, behind_bytes bigint, replay_lag interval, last_reply timestamp with time zone, slot_name text, slot_active boolean, slot_wal_status text)
    LANGUAGE plpgsql STABLE SECURITY DEFINER
    SET search_path TO 'pg_catalog', 'pg_temp'
    AS $$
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


ALTER FUNCTION public.replication_status() OWNER TO okaynauto;

--
-- Name: role_permission_save(bigint, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.role_permission_save(IN p_actor bigint, IN p_role text, IN p_permission text, IN p_level text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    IF p_role NOT IN ('cashier', 'inventory_billing') THEN PERFORM okn_fail('Only the cashier and inventory/billing roles can be changed.'); END IF;
    IF p_level NOT IN ('allowed', 'approval', 'none') THEN PERFORM okn_fail(format('Unknown access level "%s".', p_level)); END IF;
    IF okn_blank(p_permission) IS NULL THEN PERFORM okn_fail('Unknown permission.'); END IF;
    INSERT INTO role_permissions (role, permission, level, updated_by, updated_at) VALUES (p_role, p_permission, p_level, p_actor, now())
    ON CONFLICT (role, permission) DO UPDATE SET level = EXCLUDED.level, updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
END $$;


ALTER PROCEDURE public.role_permission_save(IN p_actor bigint, IN p_role text, IN p_permission text, IN p_level text) OWNER TO okaynauto;

--
-- Name: row_lock(text, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.row_lock(IN p_table text, IN p_ids jsonb DEFAULT NULL::jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $_$
BEGIN
    IF p_table NOT IN ('users', 'customers', 'customer_payments', 'products', 'purchase_orders', 'sales',
                       'suppliers', 'supplier_invoices', 'supplier_payments', 'supplier_returns') THEN
        PERFORM okn_fail(format('Rows of %s cannot be locked.', p_table));
    END IF;
    IF p_ids IS NOT NULL AND jsonb_typeof(p_ids) <> 'array' THEN PERFORM okn_fail('Give the ids as a list.'); END IF;
    EXECUTE format('SELECT 1 FROM %I WHERE $1 IS NULL OR id IN (SELECT jsonb_array_elements_text($1)::bigint) ORDER BY id FOR UPDATE', p_table)
    USING p_ids;
END $_$;


ALTER PROCEDURE public.row_lock(IN p_table text, IN p_ids jsonb) OWNER TO okaynauto;

--
-- Name: sale_add(bigint, bigint, text, bigint, jsonb, numeric, numeric, text, bigint, boolean); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.sale_add(IN p_actor bigint, IN p_id bigint, IN p_payment_type text, IN p_customer_id bigint, IN p_lines jsonb, IN p_tendered numeric DEFAULT NULL::numeric, IN p_discount numeric DEFAULT 0, IN p_discount_reason text DEFAULT NULL::text, IN p_discount_approved_by bigint DEFAULT NULL::bigint, IN p_use_credit_exception boolean DEFAULT false)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_subtotal numeric;
    v_total numeric;
    v_discount numeric := round(coalesce(p_discount, 0), 2);
BEGIN
    PERFORM okn_actor(p_actor);
    IF p_payment_type NOT IN ('cash', 'credit') THEN PERFORM okn_fail('Choose cash or credit.', 'payment_type'); END IF;
    IF p_payment_type = 'credit' AND p_customer_id IS NULL THEN PERFORM okn_fail('A credit sale needs a trusted customer.', 'customer_id'); END IF;
    IF p_customer_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN
        PERFORM okn_fail('Choose a customer from the list.', 'customer_id');
    END IF;
    IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Add at least one item.', 'items'); END IF;
    IF EXISTS (SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, quantity integer, unit_price numeric, unit_cost numeric, released integer)
               WHERE l.quantity IS NULL OR l.quantity < 1 OR l.released IS NULL OR l.released < 0 OR l.released > l.quantity
                  OR l.unit_price IS NULL OR l.unit_price < 0 OR l.unit_cost IS NULL OR l.unit_cost < 0
                  OR NOT EXISTS (SELECT 1 FROM products p WHERE p.id = l.product_id)) THEN
        PERFORM okn_fail('Every item needs a product, a quantity of at least 1 and its price.', 'items');
    END IF;

    SELECT round(sum(l.quantity * l.unit_price), 2) INTO v_subtotal
    FROM jsonb_to_recordset(p_lines) AS l(quantity integer, unit_price numeric);
    v_total := v_subtotal - v_discount;
    IF v_discount < 0 OR (v_discount > 0 AND v_discount >= v_subtotal) THEN
        PERFORM okn_fail(format('The discount must be less than the subtotal of %s.', okn_money(v_subtotal)), 'discount');
    END IF;
    IF v_discount > 0 AND okn_blank(p_discount_reason) IS NULL THEN PERFORM okn_fail('Give a reason for the discount.', 'discount_reason'); END IF;
    IF p_payment_type = 'cash' AND (p_tendered IS NULL OR p_tendered < v_total) THEN
        PERFORM okn_fail(format('The amount received is less than the total of %s.', okn_money(v_total)), 'tendered');
    END IF;

    IF p_use_credit_exception THEN
        UPDATE customers SET credit_exception_at = NULL, credit_exception_by = NULL, updated_at = now()
        WHERE id = p_customer_id AND credit_exception_at IS NOT NULL;
        IF NOT FOUND THEN PERFORM okn_fail('The owner has not allowed a credit sale for this customer.', 'customer_id'); END IF;
    END IF;

    INSERT INTO sales (id, sold_at, customer_id, payment_type, cashier_id, tendered, discount, discount_reason, discount_approved_by)
    VALUES (p_id, now(), p_customer_id, p_payment_type, p_actor,
            CASE WHEN p_payment_type = 'cash' THEN round(p_tendered, 2) END, v_discount,
            CASE WHEN v_discount > 0 THEN left(btrim(p_discount_reason), 120) END, CASE WHEN v_discount > 0 THEN p_discount_approved_by END);
    BEGIN
        INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, unit_cost, released)
        SELECT p_id, l.product_id, l.quantity, round(l.unit_price, 2), round(l.unit_cost, 2), l.released
        FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, quantity integer, unit_price numeric, unit_cost numeric, released integer)) WITH ORDINALITY AS l(product_id, quantity, unit_price, unit_cost, released, n)
        ORDER BY n;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('A product is on the sale twice: change its quantity instead.', 'items');
    END;
END $$;


ALTER PROCEDURE public.sale_add(IN p_actor bigint, IN p_id bigint, IN p_payment_type text, IN p_customer_id bigint, IN p_lines jsonb, IN p_tendered numeric, IN p_discount numeric, IN p_discount_reason text, IN p_discount_approved_by bigint, IN p_use_credit_exception boolean) OWNER TO okaynauto;

--
-- Name: sale_cancel_decide(bigint, bigint, boolean, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.sale_cancel_decide(IN p_actor bigint, IN p_id bigint, IN p_approved boolean, IN p_reason text DEFAULT NULL::text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    IF p_approved IS NULL THEN PERFORM okn_fail('Approve or reject the cancellation.'); END IF;
    IF NOT p_approved AND okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    UPDATE sales SET cancel_decided_at = now(), cancel_decided_by = p_actor, cancel_approved = p_approved,
                     cancel_decision_reason = CASE WHEN NOT p_approved THEN left(btrim(p_reason), 255) END
    WHERE id = p_id AND cancel_requested_at IS NOT NULL AND cancel_decided_at IS NULL;
    IF NOT FOUND THEN PERFORM okn_fail(format('%s has no cancellation waiting for approval.', sale_number(p_id)), 'reason'); END IF;
END $$;


ALTER PROCEDURE public.sale_cancel_decide(IN p_actor bigint, IN p_id bigint, IN p_approved boolean, IN p_reason text) OWNER TO okaynauto;

--
-- Name: sale_cancel_request(bigint, bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.sale_cancel_request(IN p_actor bigint, IN p_id bigint, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_sale sales;
BEGIN
    PERFORM okn_actor(p_actor);
    SELECT * INTO v_sale FROM sales WHERE id = p_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That sale does not exist.'); END IF;
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    IF v_sale.cancel_requested_at IS NOT NULL THEN
        PERFORM okn_fail(format('A cancellation of %s was already requested.', sale_number(p_id)), 'reason');
    END IF;
    IF EXISTS (SELECT 1 FROM sale_returns WHERE sale_id = p_id) THEN
        PERFORM okn_fail(format('Items of %s were already returned, so it cannot be cancelled.', sale_number(p_id)), 'reason');
    END IF;
    UPDATE sales SET cancel_requested_at = now(), cancel_requested_by = p_actor, cancel_reason = left(btrim(p_reason), 255) WHERE id = p_id;
END $$;


ALTER PROCEDURE public.sale_cancel_request(IN p_actor bigint, IN p_id bigint, IN p_reason text) OWNER TO okaynauto;

--
-- Name: sale_guard(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.sale_guard() RETURNS trigger
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    -- Only the totals changed (trigger sale_items_totals): always allowed.
    IF TG_OP = 'UPDATE' AND (NEW.item_count, NEW.subtotal, NEW.cost) IS DISTINCT FROM (OLD.item_count, OLD.subtotal, OLD.cost)
       AND to_jsonb(NEW) - '{item_count,subtotal,cost}'::text[] = to_jsonb(OLD) - '{item_count,subtotal,cost}'::text[] THEN
        RETURN NEW;
    END IF;
    IF TG_OP = 'UPDATE' AND OLD.cancel_approved IS TRUE THEN
        RAISE EXCEPTION 'Sale % is cancelled and cannot be changed.', sale_number(OLD.id)
            USING ERRCODE = 'check_violation';
    END IF;
    IF TG_OP = 'UPDATE' AND OLD.cancel_decided_at IS NOT NULL
       AND NEW.cancel_approved IS DISTINCT FROM OLD.cancel_approved THEN
        RAISE EXCEPTION 'The owner already decided on cancelling %.', sale_number(OLD.id)
            USING ERRCODE = 'check_violation';
    END IF;
    IF NEW.sold_at > now() + interval '5 minutes' THEN
        RAISE EXCEPTION 'A sale cannot be dated in the future (%).', NEW.sold_at
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END $$;


ALTER FUNCTION public.sale_guard() OWNER TO okaynauto;

--
-- Name: sale_items_totals(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.sale_items_totals() RETURNS trigger
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_sale bigint;
BEGIN
    FOREACH v_sale IN ARRAY ARRAY[CASE WHEN TG_OP <> 'INSERT' THEN OLD.sale_id END,
                                  CASE WHEN TG_OP <> 'DELETE' THEN NEW.sale_id END] LOOP
        CONTINUE WHEN v_sale IS NULL;
        UPDATE sales s SET (item_count, subtotal, cost) = (
            SELECT coalesce(sum(i.quantity), 0), coalesce(sum(i.quantity * i.unit_price), 0), coalesce(sum(i.quantity * i.unit_cost), 0)
            FROM sale_items i WHERE i.sale_id = v_sale)
        WHERE s.id = v_sale;
        EXIT WHEN TG_OP = 'UPDATE' AND OLD.sale_id = NEW.sale_id;
    END LOOP;
    RETURN NULL;
END $$;


ALTER FUNCTION public.sale_items_totals() OWNER TO okaynauto;

--
-- Name: sale_number(bigint); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.sale_number(p_id bigint) RETURNS text
    LANGUAGE sql IMMUTABLE PARALLEL SAFE
    AS $$
    SELECT 'SR-' || lpad(p_id::text, greatest(4, length(p_id::text)), '0')
$$;


ALTER FUNCTION public.sale_number(p_id bigint) OWNER TO okaynauto;

--
-- Name: sale_release(bigint, bigint, bigint, integer); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.sale_release(IN p_actor bigint, IN p_sale_id bigint, IN p_product_id bigint, IN p_quantity integer)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_pending integer;
BEGIN
    PERFORM okn_actor(p_actor);
    IF EXISTS (SELECT 1 FROM sales WHERE id = p_sale_id AND (cancel_approved IS TRUE OR (cancel_requested_at IS NOT NULL AND cancel_decided_at IS NULL))) THEN
        PERFORM okn_fail('This sale is cancelled or waiting on a cancellation.', 'release');
    END IF;
    SELECT quantity - released INTO v_pending FROM sale_items WHERE sale_id = p_sale_id AND product_id = p_product_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That product is not on this sale.', 'release'); END IF;
    IF p_quantity IS NULL OR p_quantity < 1 OR p_quantity > v_pending THEN
        PERFORM okn_fail(format('Only %s pending.', v_pending), format('release.%s', p_product_id));
    END IF;
    UPDATE sale_items SET released = released + p_quantity WHERE sale_id = p_sale_id AND product_id = p_product_id;
    INSERT INTO sale_releases (sale_id, product_id, quantity, released_at, released_by)
    VALUES (p_sale_id, p_product_id, p_quantity, now(), p_actor);
END $$;


ALTER PROCEDURE public.sale_release(IN p_actor bigint, IN p_sale_id bigint, IN p_product_id bigint, IN p_quantity integer) OWNER TO okaynauto;

--
-- Name: sale_return_add(bigint, bigint, bigint, text, boolean, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.sale_return_add(IN p_actor bigint, IN p_id bigint, IN p_sale_id bigint, IN p_reason text, IN p_owner_approved boolean, IN p_items jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF NOT EXISTS (SELECT 1 FROM sales WHERE id = p_sale_id) THEN PERFORM okn_fail('That sale does not exist.'); END IF;
    IF EXISTS (SELECT 1 FROM sales WHERE id = p_sale_id AND cancel_approved IS TRUE) THEN
        PERFORM okn_fail(format('%s was cancelled. Nothing can be returned.', sale_number(p_sale_id)), 'items');
    END IF;
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    IF p_items IS NULL OR jsonb_array_length(p_items) = 0 THEN PERFORM okn_fail('Choose what is returned.', 'items'); END IF;
    IF EXISTS (
        SELECT 1 FROM jsonb_to_recordset(p_items) AS i(product_id bigint, quantity integer, condition text, resolution text)
        LEFT JOIN sale_items s ON s.sale_id = p_sale_id AND s.product_id = i.product_id
        WHERE s.id IS NULL OR i.quantity IS NULL OR i.quantity < 1
           OR i.condition NOT IN ('sellable', 'damaged') OR i.resolution NOT IN ('refund', 'exchange')
           OR i.quantity > s.released - coalesce((SELECT sum(ri.quantity) FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.sale_return_id
                                                  WHERE r.sale_id = p_sale_id AND ri.product_id = i.product_id), 0)) THEN
        PERFORM okn_fail('You cannot return more than was handed over and not returned yet.', 'items');
    END IF;
    INSERT INTO sale_returns (id, sale_id, returned_at, processed_by, reason, owner_approved)
    VALUES (p_id, p_sale_id, now(), p_actor, left(btrim(p_reason), 255), coalesce(p_owner_approved, false));
    INSERT INTO sale_return_items (sale_return_id, product_id, quantity, condition, resolution)
    SELECT p_id, i.product_id, i.quantity, i.condition, i.resolution
    FROM ROWS FROM (jsonb_to_recordset(p_items) AS (product_id bigint, quantity integer, condition text, resolution text)) WITH ORDINALITY AS i(product_id, quantity, condition, resolution, n) ORDER BY n;
END $$;


ALTER PROCEDURE public.sale_return_add(IN p_actor bigint, IN p_id bigint, IN p_sale_id bigint, IN p_reason text, IN p_owner_approved boolean, IN p_items jsonb) OWNER TO okaynauto;

--
-- Name: sales_by_payment_type(date, date); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.sales_by_payment_type(p_from date, p_to date) RETURNS TABLE(payment_type text, sales bigint, amount numeric)
    LANGUAGE sql STABLE
    AS $$
    SELECT s.payment_type::text, count(*), coalesce(sum(s.subtotal - s.discount), 0)
    FROM sales s
    WHERE s.sold_at >= p_from AND s.sold_at < p_to + 1 AND s.cancel_approved IS NOT TRUE
    GROUP BY s.payment_type
$$;


ALTER FUNCTION public.sales_by_payment_type(p_from date, p_to date) OWNER TO okaynauto;

--
-- Name: sales_by_product(date, date); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.sales_by_product(p_from date, p_to date) RETURNS TABLE(product_id bigint, quantity bigint, sales numeric, cost numeric)
    LANGUAGE sql STABLE
    AS $$
    SELECT i.product_id, sum(i.quantity), sum(i.quantity * i.unit_price), sum(i.quantity * i.unit_cost)
    FROM sales s JOIN sale_items i ON i.sale_id = s.id
    WHERE s.sold_at >= p_from AND s.sold_at < p_to + 1 AND s.cancel_approved IS NOT TRUE
    GROUP BY i.product_id
$$;


ALTER FUNCTION public.sales_by_product(p_from date, p_to date) OWNER TO okaynauto;

--
-- Name: sales_figures(date, date, text); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.sales_figures(p_from date, p_to date, p_by text DEFAULT NULL::text) RETURNS TABLE(part date, sales bigint, gross numeric, discounts numeric, cost numeric)
    LANGUAGE sql STABLE
    AS $$
    SELECT CASE WHEN p_by IS NULL THEN p_from ELSE date_trunc(p_by, s.sold_at)::date END,
           count(*), coalesce(sum(s.subtotal), 0), coalesce(sum(s.discount), 0), coalesce(sum(s.cost), 0)
    FROM sales s
    WHERE s.sold_at >= p_from AND s.sold_at < p_to + 1 AND s.cancel_approved IS NOT TRUE
    GROUP BY 1 ORDER BY 1
$$;


ALTER FUNCTION public.sales_figures(p_from date, p_to date, p_by text) OWNER TO okaynauto;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: sales; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.sales (
    id bigint NOT NULL,
    sold_at timestamp(0) without time zone NOT NULL,
    customer_id bigint,
    payment_type character varying(10) NOT NULL,
    cashier_id bigint NOT NULL,
    tendered numeric(12,2),
    discount numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    discount_reason character varying(120),
    discount_approved_by bigint,
    cancel_requested_at timestamp(0) without time zone,
    cancel_requested_by bigint,
    cancel_reason character varying(255),
    cancel_decided_at timestamp(0) without time zone,
    cancel_decided_by bigint,
    cancel_approved boolean,
    cancel_decision_reason character varying(255),
    item_count integer DEFAULT 0 NOT NULL,
    subtotal numeric(12,2) DEFAULT 0 NOT NULL,
    cost numeric(12,2) DEFAULT 0 NOT NULL,
    CONSTRAINT sales_cancel_decided CHECK (((cancel_decided_at IS NULL) OR ((cancel_requested_at IS NOT NULL) AND (cancel_approved IS NOT NULL)))),
    CONSTRAINT sales_credit_has_customer CHECK ((((payment_type)::text = 'cash'::text) OR (customer_id IS NOT NULL))),
    CONSTRAINT sales_discount_reason CHECK (((discount >= (0)::numeric) AND ((discount = (0)::numeric) OR (discount_reason IS NOT NULL)))),
    CONSTRAINT sales_payment_type CHECK (((payment_type)::text = ANY ((ARRAY['cash'::character varying, 'credit'::character varying])::text[])))
);


ALTER TABLE public.sales OWNER TO okaynauto;

--
-- Name: sales_matching(text, text, text, date, date); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.sales_matching(p_q text, p_type text, p_status text, p_from date, p_to date) RETURNS SETOF public.sales
    LANGUAGE sql STABLE
    AS $_$
    SELECT s.* FROM sales s
    WHERE (p_type IS NULL OR s.payment_type = p_type)
      AND (p_from IS NULL OR s.sold_at >= p_from)
      AND (p_to IS NULL OR s.sold_at < p_to + 1)
      AND (p_status IS NULL OR CASE p_status
            WHEN 'cancelled' THEN s.cancel_approved IS TRUE
            WHEN 'cancel_requested' THEN s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL
            WHEN 'partially_released' THEN s.cancel_approved IS NOT TRUE
                AND NOT (s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
                AND EXISTS (SELECT 1 FROM sale_items i WHERE i.sale_id = s.id AND i.released < i.quantity)
            WHEN 'completed' THEN s.cancel_approved IS NOT TRUE
                AND NOT (s.cancel_requested_at IS NOT NULL AND s.cancel_decided_at IS NULL)
                AND NOT EXISTS (SELECT 1 FROM sale_items i WHERE i.sale_id = s.id AND i.released < i.quantity)
            ELSE false END)
      AND (p_q IS NULL
            OR s.id = CASE WHEN p_q ~ '^\s*(sr-?)?0*[0-9]{1,9}\s*$' THEN substring(p_q FROM '[1-9][0-9]*')::bigint END
            OR lower(sale_number(s.id)) LIKE '%' || lower(p_q) || '%'
            OR (s.customer_id IS NULL AND 'walk-in' LIKE '%' || lower(p_q) || '%')
            OR s.customer_id IN (SELECT c.id FROM customers c WHERE lower(c.name) LIKE '%' || lower(p_q) || '%')
            OR EXISTS (SELECT 1 FROM sale_items i JOIN products p ON p.id = i.product_id
                       WHERE i.sale_id = s.id AND lower(p.name) LIKE '%' || lower(p_q) || '%'))
$_$;


ALTER FUNCTION public.sales_matching(p_q text, p_type text, p_status text, p_from date, p_to date) OWNER TO okaynauto;

--
-- Name: search_sales(text, text, text, date, date, integer, integer); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.search_sales(p_q text, p_type text, p_status text, p_from date, p_to date, p_limit integer DEFAULT 25, p_offset integer DEFAULT 0) RETURNS TABLE(id bigint)
    LANGUAGE sql STABLE
    AS $$
    SELECT m.id FROM sales_matching(p_q, p_type, p_status, p_from, p_to) m
    ORDER BY m.sold_at DESC, m.id DESC
    LIMIT p_limit OFFSET p_offset
$$;


ALTER FUNCTION public.search_sales(p_q text, p_type text, p_status text, p_from date, p_to date, p_limit integer, p_offset integer) OWNER TO okaynauto;

--
-- Name: search_sales_totals(text, text, text, date, date); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.search_sales_totals(p_q text, p_type text, p_status text, p_from date, p_to date) RETURNS TABLE(matches bigint, counted bigint, items bigint, total numeric)
    LANGUAGE sql STABLE
    AS $$
    SELECT count(*),
           count(*) FILTER (WHERE m.cancel_approved IS NOT TRUE),
           coalesce(sum(m.item_count) FILTER (WHERE m.cancel_approved IS NOT TRUE), 0),
           coalesce(sum(m.subtotal - m.discount) FILTER (WHERE m.cancel_approved IS NOT TRUE), 0)
    FROM sales_matching(p_q, p_type, p_status, p_from, p_to) m
$$;


ALTER FUNCTION public.search_sales_totals(p_q text, p_type text, p_status text, p_from date, p_to date) OWNER TO okaynauto;

--
-- Name: setting_save(bigint, text, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.setting_save(IN p_actor bigint, IN p_section text, IN p_values jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $_$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    IF p_section IS NULL OR p_section !~ '^[a-z_]{2,20}$' THEN PERFORM okn_fail('Unknown settings section.'); END IF;
    IF p_values IS NULL OR jsonb_typeof(p_values) <> 'object' THEN PERFORM okn_fail('Settings must be a set of values.'); END IF;
    INSERT INTO settings (section, values, updated_by, updated_at) VALUES (p_section, p_values, p_actor, now())
    ON CONFLICT (section) DO UPDATE SET values = EXCLUDED.values, updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
END $_$;


ALTER PROCEDURE public.setting_save(IN p_actor bigint, IN p_section text, IN p_values jsonb) OWNER TO okaynauto;

--
-- Name: sign_in_attempt_add(text, bigint, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.sign_in_attempt_add(IN p_username text, IN p_user_id bigint, IN p_result text, IN p_ip text, IN p_device text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    IF p_result NOT IN ('success', 'wrong_password', 'locked', 'blocked') THEN
        PERFORM okn_fail(format('Unknown sign-in result "%s".', p_result));
    END IF;
    INSERT INTO sign_in_attempts (user_id, username, result, ip, device, at)
    VALUES (p_user_id, left(coalesce(p_username, ''), 50), p_result, left(p_ip, 45), left(p_device, 80), now());
END $$;


ALTER PROCEDURE public.sign_in_attempt_add(IN p_username text, IN p_user_id bigint, IN p_result text, IN p_ip text, IN p_device text) OWNER TO okaynauto;

--
-- Name: statement_correction_add(bigint, bigint, text, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.statement_correction_add(IN p_actor bigint, IN p_customer_id bigint, IN p_month text, IN p_number text, IN p_correction text, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $_$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    IF NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer_id) THEN PERFORM okn_fail('That customer does not exist.'); END IF;
    IF p_month IS NULL OR p_month !~ '^\d{4}-(0[1-9]|1[0-2])$' THEN PERFORM okn_fail('Choose the statement''s month.', 'month'); END IF;
    IF okn_blank(p_correction) IS NULL THEN PERFORM okn_fail('Say what is corrected.', 'correction'); END IF;
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    INSERT INTO statement_corrections (customer_id, month, statement_number, correction, reason, corrected_by, corrected_at)
    VALUES (p_customer_id, p_month, left(p_number, 30), left(btrim(p_correction), 500), left(btrim(p_reason), 255), p_actor, now());
END $_$;


ALTER PROCEDURE public.statement_correction_add(IN p_actor bigint, IN p_customer_id bigint, IN p_month text, IN p_number text, IN p_correction text, IN p_reason text) OWNER TO okaynauto;

--
-- Name: stock_count_add(bigint, bigint, text, boolean, text, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.stock_count_add(IN p_actor bigint, IN p_id bigint, IN p_scope text, IN p_complete boolean, IN p_notes text, IN p_lines jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('There are no products to count.', 'counted'); END IF;
    IF EXISTS (SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, recorded integer, counted integer, unit_cost numeric)
               WHERE l.counted < 0) THEN
        PERFORM okn_fail('A counted quantity cannot be negative.', 'counted');
    END IF;
    INSERT INTO stock_counts (id, date, scope, counted_by, status, started_at, completed_at, notes)
    VALUES (p_id, current_date, left(coalesce(okn_blank(p_scope), 'All products'), 120), p_actor,
            CASE WHEN p_complete THEN 'completed' ELSE 'in_progress' END, now(), CASE WHEN p_complete THEN now() END, left(okn_blank(p_notes), 255));
    INSERT INTO stock_count_lines (stock_count_id, product_id, recorded, counted, unit_cost)
    SELECT p_id, l.product_id, l.recorded, l.counted, l.unit_cost
    FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, recorded integer, counted integer, unit_cost numeric)) WITH ORDINALITY AS l(product_id, recorded, counted, unit_cost, n) ORDER BY n;
END $$;


ALTER PROCEDURE public.stock_count_add(IN p_actor bigint, IN p_id bigint, IN p_scope text, IN p_complete boolean, IN p_notes text, IN p_lines jsonb) OWNER TO okaynauto;

--
-- Name: stock_movement_apply(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.stock_movement_apply() RETURNS trigger
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_stock integer;
    v_level integer;
BEGIN
    SELECT stock INTO v_stock FROM products WHERE id = NEW.product_id FOR UPDATE;
    IF v_stock + NEW.quantity < 0 THEN
        RAISE EXCEPTION 'Only % in stock: the stock cannot go below zero.', v_stock
            USING ERRCODE = 'check_violation', TABLE = 'products';
    END IF;

    -- The product's own low-stock level (FR-INV-10).
    UPDATE products SET stock = stock + NEW.quantity, updated_at = now()
        WHERE id = NEW.product_id RETURNING stock, low_stock_level INTO v_stock, v_level;

    IF v_stock <= v_level THEN
        INSERT INTO stock_alerts (product_id, stock_movement_id, stock, low_stock_level)
        VALUES (NEW.product_id, NEW.id, v_stock, v_level)
        ON CONFLICT (product_id) WHERE resolved_at IS NULL DO NOTHING;
    ELSE
        UPDATE stock_alerts SET resolved_at = now()
        WHERE product_id = NEW.product_id AND resolved_at IS NULL;
    END IF;
    RETURN NULL;
END $$;


ALTER FUNCTION public.stock_movement_apply() OWNER TO okaynauto;

--
-- Name: stock_movement_fill(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.stock_movement_fill() RETURNS trigger
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    -- The cost of these items: the product's cost now, unless the caller knows it (a delivery).
    IF NEW.unit_cost IS NULL THEN
        SELECT cost INTO NEW.unit_cost FROM products WHERE id = NEW.product_id;
    END IF;
    NEW.at := COALESCE(NEW.at, now());
    RETURN NEW;
END $$;


ALTER FUNCTION public.stock_movement_fill() OWNER TO okaynauto;

--
-- Name: stock_movements_read_only(); Type: FUNCTION; Schema: public; Owner: okaynauto
--

CREATE FUNCTION public.stock_movements_read_only() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
    BEGIN
        RAISE EXCEPTION 'Stock movements cannot be changed or deleted.';
    END;
    $$;


ALTER FUNCTION public.stock_movements_read_only() OWNER TO okaynauto;

--
-- Name: stock_post(bigint, bigint, text, text, text, integer, numeric, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.stock_post(IN p_actor bigint, IN p_product_id bigint, IN p_type text, IN p_source text, IN p_reference text, IN p_quantity integer, IN p_unit_cost numeric DEFAULT NULL::numeric, IN p_notes text DEFAULT NULL::text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF NOT EXISTS (SELECT 1 FROM products WHERE id = p_product_id) THEN PERFORM okn_fail('That product does not exist.', 'product_id'); END IF;
    IF p_type NOT IN ('stock_in', 'stock_out', 'adjustment') THEN PERFORM okn_fail(format('Unknown movement type "%s".', p_type)); END IF;
    IF p_quantity IS NULL OR p_quantity = 0
       OR (p_type = 'stock_in' AND p_quantity < 0) OR (p_type = 'stock_out' AND p_quantity > 0) THEN
        PERFORM okn_fail('Enter a quantity other than zero (in: more, out: less).', 'quantity');
    END IF;
    IF okn_blank(p_source) IS NULL OR okn_blank(p_reference) IS NULL THEN PERFORM okn_fail('A stock movement needs a source and a reference.'); END IF;
    IF p_unit_cost IS NOT NULL AND p_unit_cost < 0 THEN PERFORM okn_fail('The cost cannot be negative.'); END IF;
    INSERT INTO stock_movements (product_id, at, type, source, reference, quantity, unit_cost, notes, user_id)
    VALUES (p_product_id, now(), p_type, left(p_source, 40), left(p_reference, 40), p_quantity, p_unit_cost, left(p_notes, 255), p_actor);
END $$;


ALTER PROCEDURE public.stock_post(IN p_actor bigint, IN p_product_id bigint, IN p_type text, IN p_source text, IN p_reference text, IN p_quantity integer, IN p_unit_cost numeric, IN p_notes text) OWNER TO okaynauto;

--
-- Name: supplier_add(bigint, text, text, text, text, text, text, text, text, jsonb, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_add(IN p_actor bigint, IN p_code text, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb, INOUT p_id bigint DEFAULT NULL::bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $_$
BEGIN
    PERFORM okn_actor(p_actor);
    PERFORM okn_check_supplier(p_name, p_payment_term, p_phone, p_agents);
    IF p_code IS NULL OR p_code !~ '^SUP-[A-Z]+$' THEN PERFORM okn_fail('A supplier code looks like SUP-A.'); END IF;
    BEGIN
        INSERT INTO suppliers (code, name, payment_term, status, phone, email, address, tin, since, notes,
                               created_by, updated_by, created_at, updated_at)
        VALUES (p_code, btrim(p_name), p_payment_term, 'active', btrim(p_phone), okn_blank(p_email), okn_blank(p_address),
                okn_blank(p_tin), current_date, okn_blank(p_notes), p_actor, p_actor, now(), now())
        RETURNING id INTO p_id;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('A supplier with this name or code already exists.', 'name');
    END;
    PERFORM okn_save_agents(p_id, p_agents);
END $_$;


ALTER PROCEDURE public.supplier_add(IN p_actor bigint, IN p_code text, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb, INOUT p_id bigint) OWNER TO okaynauto;

--
-- Name: supplier_change(bigint, bigint, text, text, text, text, text, text, text, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    PERFORM okn_check_supplier(p_name, p_payment_term, p_phone, p_agents);
    BEGIN
        UPDATE suppliers SET name = btrim(p_name), payment_term = p_payment_term, phone = btrim(p_phone), email = okn_blank(p_email),
                             address = okn_blank(p_address), tin = okn_blank(p_tin), notes = okn_blank(p_notes),
                             updated_by = p_actor, updated_at = now()
        WHERE id = p_id;
        IF NOT FOUND THEN PERFORM okn_fail('That supplier does not exist.'); END IF;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('A supplier with this name already exists.', 'name');
    END;
    PERFORM okn_save_agents(p_id, p_agents);
END $$;


ALTER PROCEDURE public.supplier_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb) OWNER TO okaynauto;

--
-- Name: supplier_payment_add(bigint, bigint, bigint, date, numeric, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_payment_add(IN p_actor bigint, IN p_id bigint, IN p_invoice_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference text, IN p_note text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_left numeric;
BEGIN
    PERFORM okn_actor(p_actor);
    SELECT i.amount - coalesce((SELECT sum(p.amount) FROM supplier_payments p WHERE p.supplier_invoice_id = i.id AND p.status = 'posted'), 0)
    INTO v_left FROM supplier_invoices i WHERE i.id = p_invoice_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That invoice does not exist.'); END IF;
    IF p_amount IS NULL OR p_amount <= 0 THEN PERFORM okn_fail('Enter an amount above zero.', 'amount'); END IF;
    IF p_amount > v_left THEN PERFORM okn_fail(format('The amount cannot be more than the balance of %s.', okn_money(v_left)), 'amount'); END IF;
    IF okn_blank(p_method) IS NULL THEN PERFORM okn_fail('Choose how it was paid.', 'method'); END IF;
    IF okn_blank(p_reference) IS NULL THEN PERFORM okn_fail('Enter the check or reference number.', 'reference'); END IF;
    INSERT INTO supplier_payments (id, supplier_invoice_id, paid_on, amount, method, reference, note, recorded_by, recorded_at, status)
    VALUES (p_id, p_invoice_id, p_paid_on, round(p_amount, 2), p_method, btrim(p_reference), left(okn_blank(p_note), 255), p_actor, now(), 'posted');
END $$;


ALTER PROCEDURE public.supplier_payment_add(IN p_actor bigint, IN p_id bigint, IN p_invoice_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference text, IN p_note text) OWNER TO okaynauto;

--
-- Name: supplier_payment_void(bigint, bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    UPDATE supplier_payments SET status = 'voided', voided_at = now(), voided_by = p_actor, void_reason = left(btrim(p_reason), 255)
    WHERE id = p_id AND status = 'posted';
    IF NOT FOUND THEN PERFORM okn_fail('Only a posted payment can be voided.', 'reason'); END IF;
END $$;


ALTER PROCEDURE public.supplier_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) OWNER TO okaynauto;

--
-- Name: supplier_product_link(bigint, bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_product_link(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
    BEGIN
        PERFORM okn_actor(p_actor);
        IF NOT EXISTS (SELECT 1 FROM suppliers WHERE id = p_supplier_id) THEN PERFORM okn_fail('Choose a supplier.', 'suppliers'); END IF;
        IF NOT EXISTS (SELECT 1 FROM products WHERE id = p_product_id) THEN PERFORM okn_fail('Choose a product.', 'product_id'); END IF;
        INSERT INTO supplier_products (supplier_id, product_id, removed_at, updated_by, updated_at)
        VALUES (p_supplier_id, p_product_id, NULL, p_actor, now())
        ON CONFLICT (supplier_id, product_id) DO UPDATE SET removed_at = NULL,
            updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
    END $$;


ALTER PROCEDURE public.supplier_product_link(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) OWNER TO okaynauto;

--
-- Name: supplier_product_quote(bigint, bigint, bigint, numeric); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_product_quote(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint, IN p_cost numeric)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF p_cost IS NULL OR p_cost <= 0 THEN PERFORM okn_fail('Enter a cost above zero.', 'cost'); END IF;
    IF NOT EXISTS (SELECT 1 FROM suppliers WHERE id = p_supplier_id) THEN PERFORM okn_fail('That supplier does not exist.'); END IF;
    IF NOT EXISTS (SELECT 1 FROM products WHERE id = p_product_id) THEN PERFORM okn_fail('Choose a product.', 'product_id'); END IF;
    INSERT INTO supplier_products (supplier_id, product_id, quoted_cost, quoted_on, removed_at, updated_by, updated_at)
    VALUES (p_supplier_id, p_product_id, round(p_cost, 2), current_date, NULL, p_actor, now())
    ON CONFLICT (supplier_id, product_id) DO UPDATE SET quoted_cost = EXCLUDED.quoted_cost, quoted_on = EXCLUDED.quoted_on,
        removed_at = NULL, updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
END $$;


ALTER PROCEDURE public.supplier_product_quote(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint, IN p_cost numeric) OWNER TO okaynauto;

--
-- Name: supplier_product_remove(bigint, bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_product_remove(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    INSERT INTO supplier_products (supplier_id, product_id, removed_at, updated_by, updated_at)
    VALUES (p_supplier_id, p_product_id, now(), p_actor, now())
    ON CONFLICT (supplier_id, product_id) DO UPDATE SET removed_at = EXCLUDED.removed_at,
        updated_by = EXCLUDED.updated_by, updated_at = EXCLUDED.updated_at;
END $$;


ALTER PROCEDURE public.supplier_product_remove(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) OWNER TO okaynauto;

--
-- Name: supplier_return_add(bigint, bigint, bigint, text, text, jsonb); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_return_add(IN p_actor bigint, IN p_id bigint, IN p_delivery_id bigint, IN p_resolution text, IN p_reason text, IN p_lines jsonb)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF NOT EXISTS (SELECT 1 FROM deliveries WHERE id = p_delivery_id) THEN PERFORM okn_fail('That delivery does not exist.'); END IF;
    IF p_resolution NOT IN ('replacement', 'credit') THEN PERFORM okn_fail('Choose replacement or credit.', 'resolution'); END IF;
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    IF p_lines IS NULL OR jsonb_array_length(p_lines) = 0 THEN PERFORM okn_fail('Choose what goes back.', 'items'); END IF;
    IF EXISTS (
        SELECT 1 FROM jsonb_to_recordset(p_lines) AS l(product_id bigint, quantity integer, unit_cost numeric)
        LEFT JOIN delivery_lines dl ON dl.delivery_id = p_delivery_id AND dl.product_id = l.product_id
        WHERE l.quantity IS NULL OR l.quantity < 1 OR dl.id IS NULL
           OR l.quantity > dl.accepted - coalesce((SELECT sum(rl.quantity) FROM supplier_return_lines rl JOIN supplier_returns r ON r.id = rl.supplier_return_id
                                                   WHERE r.delivery_id = p_delivery_id AND rl.product_id = l.product_id), 0)) THEN
        PERFORM okn_fail('You cannot return more than was accepted and not returned yet.', 'items');
    END IF;
    INSERT INTO supplier_returns (id, delivery_id, returned_at, returned_by, resolution, reason)
    VALUES (p_id, p_delivery_id, now(), p_actor, p_resolution, left(btrim(p_reason), 255));
    INSERT INTO supplier_return_lines (supplier_return_id, product_id, quantity, unit_cost)
    SELECT p_id, l.product_id, l.quantity, l.unit_cost
    FROM ROWS FROM (jsonb_to_recordset(p_lines) AS (product_id bigint, quantity integer, unit_cost numeric)) WITH ORDINALITY AS l(product_id, quantity, unit_cost, n) ORDER BY n;
END $$;


ALTER PROCEDURE public.supplier_return_add(IN p_actor bigint, IN p_id bigint, IN p_delivery_id bigint, IN p_resolution text, IN p_reason text, IN p_lines jsonb) OWNER TO okaynauto;

--
-- Name: supplier_return_replaced(bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_return_replaced(IN p_actor bigint, IN p_id bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    UPDATE supplier_returns SET replaced_at = now(), replaced_by = p_actor
    WHERE id = p_id AND resolution = 'replacement' AND replaced_at IS NULL;
    IF NOT FOUND THEN PERFORM okn_fail('This return is not waiting for a replacement.', 'return'); END IF;
END $$;


ALTER PROCEDURE public.supplier_return_replaced(IN p_actor bigint, IN p_id bigint) OWNER TO okaynauto;

--
-- Name: supplier_status_set(bigint, bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.supplier_status_set(IN p_actor bigint, IN p_id bigint, IN p_status text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor);
    IF p_status NOT IN ('active', 'inactive') THEN PERFORM okn_fail('A supplier is active or inactive.'); END IF;
    UPDATE suppliers SET status = p_status, updated_by = p_actor, updated_at = now() WHERE id = p_id;
    IF NOT FOUND THEN PERFORM okn_fail('That supplier does not exist.'); END IF;
END $$;


ALTER PROCEDURE public.supplier_status_set(IN p_actor bigint, IN p_id bigint, IN p_status text) OWNER TO okaynauto;

--
-- Name: user_add(bigint, text, text, text, text, text, text, text, boolean, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_add(IN p_actor bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text, IN p_password_hash text, IN p_must_change boolean, INOUT p_id bigint DEFAULT NULL::bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the full name.', 'name'); END IF;
    IF okn_blank(p_username) IS NULL THEN PERFORM okn_fail('Enter a username.', 'username'); END IF;
    IF p_role NOT IN ('owner', 'cashier', 'inventory_billing') THEN PERFORM okn_fail('Choose a role.', 'role'); END IF;
    BEGIN
        INSERT INTO users (name, username, role, status, phone, email, notes, password, must_change_password,
                           created_by, created_at, updated_at)
        VALUES (btrim(p_name), lower(btrim(p_username)), p_role, 'active', okn_blank(p_phone), okn_blank(p_email),
                okn_blank(p_notes), okn_password_hash(p_password_hash), coalesce(p_must_change, true), p_actor, now(), now())
        RETURNING id INTO p_id;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('This username is already taken.', 'username');
    END;
END $$;


ALTER PROCEDURE public.user_add(IN p_actor bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text, IN p_password_hash text, IN p_must_change boolean, INOUT p_id bigint) OWNER TO okaynauto;

--
-- Name: user_change(bigint, bigint, text, text, text, text, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_user users;
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    SELECT * INTO v_user FROM users WHERE id = p_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That user does not exist.'); END IF;
    IF okn_blank(p_name) IS NULL THEN PERFORM okn_fail('Enter the full name.', 'name'); END IF;
    IF okn_blank(p_username) IS NULL THEN PERFORM okn_fail('Enter a username.', 'username'); END IF;
    IF p_role NOT IN ('owner', 'cashier', 'inventory_billing') THEN PERFORM okn_fail('Choose a role.', 'role'); END IF;
    IF v_user.role = 'owner' AND p_role <> 'owner' AND v_user.status = 'active'
       AND NOT EXISTS (SELECT 1 FROM users WHERE role = 'owner' AND status = 'active' AND id <> p_id) THEN
        PERFORM okn_fail('This is the only active owner: the role cannot change.', 'role');
    END IF;
    BEGIN
        UPDATE users SET name = btrim(p_name), username = lower(btrim(p_username)), role = p_role,
                         phone = okn_blank(p_phone), email = okn_blank(p_email), notes = okn_blank(p_notes), updated_at = now()
        WHERE id = p_id;
    EXCEPTION WHEN unique_violation THEN
        PERFORM okn_fail('This username is already taken.', 'username');
    END;
END $$;


ALTER PROCEDURE public.user_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text) OWNER TO okaynauto;

--
-- Name: user_deactivate(bigint, bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_deactivate(IN p_actor bigint, IN p_id bigint, IN p_reason text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
DECLARE
    v_user users;
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    SELECT * INTO v_user FROM users WHERE id = p_id FOR UPDATE;
    IF NOT FOUND THEN PERFORM okn_fail('That user does not exist.'); END IF;
    IF v_user.status = 'inactive' THEN PERFORM okn_fail('This account is already inactive.'); END IF;
    IF okn_blank(p_reason) IS NULL THEN PERFORM okn_fail('Give a reason.', 'reason'); END IF;
    IF p_id = p_actor THEN PERFORM okn_fail('You cannot deactivate your own account.'); END IF;
    IF v_user.role = 'owner' AND NOT EXISTS (SELECT 1 FROM users WHERE role = 'owner' AND status = 'active' AND id <> p_id) THEN
        PERFORM okn_fail('This is the only active owner: it cannot be deactivated.');
    END IF;
    UPDATE users SET status = 'inactive', deactivated_at = now(), deactivated_by = p_actor,
                     deactivation_reason = left(btrim(p_reason), 255), updated_at = now()
    WHERE id = p_id;
END $$;


ALTER PROCEDURE public.user_deactivate(IN p_actor bigint, IN p_id bigint, IN p_reason text) OWNER TO okaynauto;

--
-- Name: user_password_change_own(bigint, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_password_change_own(IN p_user_id bigint, IN p_password_hash text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_user_id);
    UPDATE users SET password = okn_password_hash(p_password_hash), must_change_password = false,
                     password_changed_at = now(), updated_at = now()
    WHERE id = p_user_id;
END $$;


ALTER PROCEDURE public.user_password_change_own(IN p_user_id bigint, IN p_password_hash text) OWNER TO okaynauto;

--
-- Name: user_password_set(bigint, bigint, text, boolean); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_password_set(IN p_actor bigint, IN p_id bigint, IN p_password_hash text, IN p_must_change boolean)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    UPDATE users SET password = okn_password_hash(p_password_hash), must_change_password = coalesce(p_must_change, true),
                     password_changed_at = now(), failed_attempts = 0, locked_at = NULL, status = 'active', updated_at = now()
    WHERE id = p_id;
    IF NOT FOUND THEN PERFORM okn_fail('That user does not exist.'); END IF;
END $$;


ALTER PROCEDURE public.user_password_set(IN p_actor bigint, IN p_id bigint, IN p_password_hash text, IN p_must_change boolean) OWNER TO okaynauto;

--
-- Name: user_reactivate(bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_reactivate(IN p_actor bigint, IN p_id bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    UPDATE users SET status = 'active', failed_attempts = 0, locked_at = NULL, deactivated_at = NULL,
                     deactivated_by = NULL, deactivation_reason = NULL, updated_at = now()
    WHERE id = p_id AND status = 'inactive';
    IF NOT FOUND THEN PERFORM okn_fail('Only an inactive account can be reactivated.'); END IF;
END $$;


ALTER PROCEDURE public.user_reactivate(IN p_actor bigint, IN p_id bigint) OWNER TO okaynauto;

--
-- Name: user_sign_in_failed(bigint, integer, boolean, integer); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_sign_in_failed(IN p_user_id bigint, IN p_max integer, INOUT p_locked boolean DEFAULT NULL::boolean, INOUT p_attempts integer DEFAULT NULL::integer)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    IF p_max IS NULL OR p_max < 1 THEN
        PERFORM okn_fail('The number of wrong passwords before locking must be at least 1.');
    END IF;
    UPDATE users SET failed_attempts = failed_attempts + 1,
                     status = CASE WHEN failed_attempts + 1 >= p_max THEN 'locked' ELSE status END,
                     locked_at = CASE WHEN failed_attempts + 1 >= p_max THEN now() ELSE locked_at END,
                     updated_at = now()
    WHERE id = p_user_id AND status = 'active'
    RETURNING failed_attempts, status = 'locked' INTO p_attempts, p_locked;
    IF NOT FOUND THEN
        PERFORM okn_fail('No active account with that username.');
    END IF;
END $$;


ALTER PROCEDURE public.user_sign_in_failed(IN p_user_id bigint, IN p_max integer, INOUT p_locked boolean, INOUT p_attempts integer) OWNER TO okaynauto;

--
-- Name: user_sign_in_succeeded(bigint, text, text); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_sign_in_succeeded(IN p_user_id bigint, IN p_device text, IN p_password_hash text DEFAULT NULL::text)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    UPDATE users SET failed_attempts = 0, last_login_at = now(), last_login_device = left(p_device, 80),
                     password = CASE WHEN p_password_hash IS NULL THEN password ELSE okn_password_hash(p_password_hash) END,
                     updated_at = now()
    WHERE id = p_user_id AND status = 'active';
    IF NOT FOUND THEN
        PERFORM okn_fail('This account cannot sign in.');
    END IF;
END $$;


ALTER PROCEDURE public.user_sign_in_succeeded(IN p_user_id bigint, IN p_device text, IN p_password_hash text) OWNER TO okaynauto;

--
-- Name: user_unlock(bigint, bigint); Type: PROCEDURE; Schema: public; Owner: okaynauto
--

CREATE PROCEDURE public.user_unlock(IN p_actor bigint, IN p_id bigint)
    LANGUAGE plpgsql SECURITY DEFINER
    SET search_path TO 'public', 'pg_temp'
    AS $$
BEGIN
    PERFORM okn_actor(p_actor, 'owner');
    UPDATE users SET status = 'active', failed_attempts = 0, locked_at = NULL, updated_at = now()
    WHERE id = p_id AND status = 'locked';
    IF NOT FOUND THEN PERFORM okn_fail('Only a locked account can be unlocked.'); END IF;
END $$;


ALTER PROCEDURE public.user_unlock(IN p_actor bigint, IN p_id bigint) OWNER TO okaynauto;

--
-- Name: audit_logs; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.audit_logs (
    id bigint NOT NULL,
    at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    user_id bigint,
    module character varying(40) NOT NULL,
    event character varying(20) NOT NULL,
    action character varying(120) NOT NULL,
    reference character varying(80),
    description text,
    changes jsonb,
    reason character varying(500),
    ip character varying(45),
    device character varying(80)
);


ALTER TABLE public.audit_logs OWNER TO okaynauto;

--
-- Name: audit_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.audit_logs_id_seq OWNER TO okaynauto;

--
-- Name: audit_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.audit_logs_id_seq OWNED BY public.audit_logs.id;


--
-- Name: backup_restores; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.backup_restores (
    id bigint NOT NULL,
    backup_id bigint,
    file_name character varying(120) NOT NULL,
    backup_taken_at timestamp(0) without time zone,
    safety_backup_id bigint,
    reason character varying(500) NOT NULL,
    status character varying(10) NOT NULL,
    error character varying(500),
    started_at timestamp(0) without time zone NOT NULL,
    finished_at timestamp(0) without time zone,
    restored_by bigint NOT NULL,
    CONSTRAINT backup_restores_status_check CHECK ((((status)::text = 'completed'::text) OR (((status)::text = 'failed'::text) AND (error IS NOT NULL))))
);


ALTER TABLE public.backup_restores OWNER TO okaynauto;

--
-- Name: backup_restores_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.backup_restores_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.backup_restores_id_seq OWNER TO okaynauto;

--
-- Name: backup_restores_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.backup_restores_id_seq OWNED BY public.backup_restores.id;


--
-- Name: backup_schedule; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.backup_schedule (
    id smallint DEFAULT '1'::smallint NOT NULL,
    enabled boolean DEFAULT true NOT NULL,
    run_at time(0) without time zone DEFAULT '19:00:00'::time without time zone NOT NULL,
    keep smallint DEFAULT '14'::smallint NOT NULL,
    location character varying(255) NOT NULL,
    copy_to_usb boolean DEFAULT false NOT NULL,
    usb_location character varying(255),
    updated_by bigint,
    updated_at timestamp(0) without time zone,
    CONSTRAINT backup_schedule_keep_check CHECK (((keep >= 1) AND (keep <= 365))),
    CONSTRAINT backup_schedule_one_row CHECK ((id = 1)),
    CONSTRAINT backup_schedule_usb_check CHECK (((NOT copy_to_usb) OR (usb_location IS NOT NULL)))
);


ALTER TABLE public.backup_schedule OWNER TO okaynauto;

--
-- Name: backups; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.backups (
    id bigint NOT NULL,
    file_name character varying(120) NOT NULL,
    type character varying(20) NOT NULL,
    status character varying(10) NOT NULL,
    size_bytes bigint,
    started_at timestamp(0) without time zone NOT NULL,
    finished_at timestamp(0) without time zone,
    usb_copied_at timestamp(0) without time zone,
    error character varying(500),
    note character varying(500),
    created_by bigint,
    folder character varying(255),
    CONSTRAINT backups_finished_check CHECK (((finished_at IS NULL) OR (finished_at >= started_at))),
    CONSTRAINT backups_status_check CHECK (((((status)::text = 'completed'::text) AND (size_bytes IS NOT NULL) AND (finished_at IS NOT NULL) AND (error IS NULL)) OR (((status)::text = 'failed'::text) AND (error IS NOT NULL)))),
    CONSTRAINT backups_type_check CHECK (((type)::text = ANY ((ARRAY['automatic'::character varying, 'manual'::character varying, 'before_restore'::character varying])::text[])))
);


ALTER TABLE public.backups OWNER TO okaynauto;

--
-- Name: backups_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.backups_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.backups_id_seq OWNER TO okaynauto;

--
-- Name: backups_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.backups_id_seq OWNED BY public.backups.id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);


ALTER TABLE public.cache OWNER TO okaynauto;

--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);


ALTER TABLE public.cache_locks OWNER TO okaynauto;

--
-- Name: categories; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.categories (
    id bigint NOT NULL,
    name character varying(60) NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


ALTER TABLE public.categories OWNER TO okaynauto;

--
-- Name: categories_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.categories_id_seq OWNER TO okaynauto;

--
-- Name: categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.categories_id_seq OWNED BY public.categories.id;


--
-- Name: customer_payment_corrections; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.customer_payment_corrections (
    id bigint NOT NULL,
    customer_payment_id bigint NOT NULL,
    old_amount numeric(12,2) NOT NULL,
    old_method character varying(10) NOT NULL,
    old_reference_no character varying(40),
    new_amount numeric(12,2) NOT NULL,
    new_method character varying(10) NOT NULL,
    new_reference_no character varying(40),
    reason character varying(255) NOT NULL,
    corrected_by bigint NOT NULL,
    corrected_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.customer_payment_corrections OWNER TO okaynauto;

--
-- Name: customer_payment_corrections_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.customer_payment_corrections_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.customer_payment_corrections_id_seq OWNER TO okaynauto;

--
-- Name: customer_payment_corrections_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.customer_payment_corrections_id_seq OWNED BY public.customer_payment_corrections.id;


--
-- Name: customer_payments; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.customer_payments (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    paid_on date NOT NULL,
    amount numeric(12,2) NOT NULL,
    method character varying(10) NOT NULL,
    reference_no character varying(40),
    notes character varying(500),
    received_by bigint NOT NULL,
    recorded_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    status character varying(10) DEFAULT 'posted'::character varying NOT NULL,
    voided_at timestamp(0) without time zone,
    voided_by bigint,
    void_reason character varying(255),
    CONSTRAINT customer_payments_status CHECK ((((status)::text = 'posted'::text) OR (((status)::text = 'voided'::text) AND (voided_at IS NOT NULL) AND (void_reason IS NOT NULL)))),
    CONSTRAINT customer_payments_values CHECK (((amount > (0)::numeric) AND ((((method)::text = 'cash'::text) AND (reference_no IS NULL)) OR (((method)::text = 'check'::text) AND (reference_no IS NOT NULL)))))
);


ALTER TABLE public.customer_payments OWNER TO okaynauto;

--
-- Name: customer_payments_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.customer_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.customer_payments_id_seq OWNER TO okaynauto;

--
-- Name: customer_payments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.customer_payments_id_seq OWNED BY public.customer_payments.id;


--
-- Name: customer_refunds; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.customer_refunds (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    refunded_on date NOT NULL,
    amount numeric(12,2) NOT NULL,
    method character varying(10) NOT NULL,
    reference_no character varying(40),
    reason character varying(255) NOT NULL,
    refunded_by bigint NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT customer_refunds_values CHECK (((amount > (0)::numeric) AND ((((method)::text = 'cash'::text) AND (reference_no IS NULL)) OR (((method)::text = 'check'::text) AND (reference_no IS NOT NULL)))))
);


ALTER TABLE public.customer_refunds OWNER TO okaynauto;

--
-- Name: customer_refunds_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.customer_refunds_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.customer_refunds_id_seq OWNER TO okaynauto;

--
-- Name: customer_refunds_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.customer_refunds_id_seq OWNED BY public.customer_refunds.id;


--
-- Name: customers; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.customers (
    id bigint NOT NULL,
    name character varying(120) NOT NULL,
    contact_person character varying(80),
    phone character varying(30) NOT NULL,
    address character varying(255),
    notes character varying(500),
    approved_on date NOT NULL,
    approved_by bigint,
    added_by bigint,
    credit_exception_at timestamp(0) without time zone,
    credit_exception_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


ALTER TABLE public.customers OWNER TO okaynauto;

--
-- Name: customers_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.customers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.customers_id_seq OWNER TO okaynauto;

--
-- Name: customers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.customers_id_seq OWNED BY public.customers.id;


--
-- Name: deliveries; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.deliveries (
    id bigint NOT NULL,
    purchase_order_id bigint NOT NULL,
    received_at timestamp(0) without time zone NOT NULL,
    received_by bigint NOT NULL,
    notes character varying(500),
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.deliveries OWNER TO okaynauto;

--
-- Name: deliveries_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.deliveries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.deliveries_id_seq OWNER TO okaynauto;

--
-- Name: deliveries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.deliveries_id_seq OWNED BY public.deliveries.id;


--
-- Name: delivery_lines; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.delivery_lines (
    id bigint NOT NULL,
    delivery_id bigint NOT NULL,
    product_id bigint NOT NULL,
    accepted integer NOT NULL,
    rejected integer DEFAULT 0 NOT NULL,
    reject_reason character varying(20),
    unit_cost numeric(12,2) NOT NULL,
    CONSTRAINT delivery_lines_quantities CHECK ((((accepted + rejected) > 0) AND (unit_cost > (0)::numeric) AND ((rejected = 0) OR (reject_reason IS NOT NULL))))
);


ALTER TABLE public.delivery_lines OWNER TO okaynauto;

--
-- Name: delivery_lines_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.delivery_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.delivery_lines_id_seq OWNER TO okaynauto;

--
-- Name: delivery_lines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.delivery_lines_id_seq OWNED BY public.delivery_lines.id;


--
-- Name: document_sequences; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.document_sequences (
    prefix character varying(10) NOT NULL,
    last_number integer DEFAULT 0 NOT NULL
);


ALTER TABLE public.document_sequences OWNER TO okaynauto;

--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection character varying(255) NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.failed_jobs OWNER TO okaynauto;

--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.failed_jobs_id_seq OWNER TO okaynauto;

--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


ALTER TABLE public.job_batches OWNER TO okaynauto;

--
-- Name: jobs; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


ALTER TABLE public.jobs OWNER TO okaynauto;

--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.jobs_id_seq OWNER TO okaynauto;

--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


ALTER TABLE public.migrations OWNER TO okaynauto;

--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.migrations_id_seq OWNER TO okaynauto;

--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: product_conversions; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.product_conversions (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    unit character varying(20) NOT NULL,
    quantity integer NOT NULL
);


ALTER TABLE public.product_conversions OWNER TO okaynauto;

--
-- Name: product_conversions_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.product_conversions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.product_conversions_id_seq OWNER TO okaynauto;

--
-- Name: product_conversions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.product_conversions_id_seq OWNED BY public.product_conversions.id;


--
-- Name: product_prices; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.product_prices (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    at timestamp(0) without time zone NOT NULL,
    change character varying(40) NOT NULL,
    note character varying(255),
    cost numeric(12,2) NOT NULL,
    markup smallint NOT NULL,
    price numeric(12,2) NOT NULL,
    user_id bigint
);


ALTER TABLE public.product_prices OWNER TO okaynauto;

--
-- Name: product_prices_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.product_prices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.product_prices_id_seq OWNER TO okaynauto;

--
-- Name: product_prices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.product_prices_id_seq OWNED BY public.product_prices.id;


--
-- Name: products; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.products (
    id bigint NOT NULL,
    sku character varying(40) NOT NULL,
    name character varying(120) NOT NULL,
    category_id bigint NOT NULL,
    brand character varying(60),
    unit character varying(20) NOT NULL,
    cost numeric(12,2) NOT NULL,
    markup smallint NOT NULL,
    stock integer DEFAULT 0 NOT NULL,
    created_by bigint,
    updated_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    low_stock_level integer DEFAULT 5 NOT NULL,
    CONSTRAINT products_cost_not_negative CHECK ((cost >= (0)::numeric)),
    CONSTRAINT products_low_stock_level_check CHECK (((low_stock_level >= 0) AND (low_stock_level <= 100000))),
    CONSTRAINT products_stock_not_negative CHECK ((stock >= 0))
);


ALTER TABLE public.products OWNER TO okaynauto;

--
-- Name: COLUMN products.low_stock_level; Type: COMMENT; Schema: public; Owner: okaynauto
--

COMMENT ON COLUMN public.products.low_stock_level IS 'Low stock at or below this quantity on hand (FR-INV-10); set by the owner.';


--
-- Name: products_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.products_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.products_id_seq OWNER TO okaynauto;

--
-- Name: products_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.products_id_seq OWNED BY public.products.id;


--
-- Name: purchase_order_lines; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.purchase_order_lines (
    id bigint NOT NULL,
    purchase_order_id bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity integer NOT NULL,
    unit_cost numeric(12,2) NOT NULL,
    CONSTRAINT purchase_order_lines_positive CHECK (((quantity > 0) AND (unit_cost > (0)::numeric)))
);


ALTER TABLE public.purchase_order_lines OWNER TO okaynauto;

--
-- Name: purchase_order_lines_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.purchase_order_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.purchase_order_lines_id_seq OWNER TO okaynauto;

--
-- Name: purchase_order_lines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.purchase_order_lines_id_seq OWNED BY public.purchase_order_lines.id;


--
-- Name: purchase_orders; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.purchase_orders (
    id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    date date NOT NULL,
    ordered_at timestamp(0) without time zone NOT NULL,
    expected date,
    notes character varying(500),
    ordered_by bigint NOT NULL,
    cancelled_at timestamp(0) without time zone,
    cancelled_by bigint,
    cancel_reason character varying(255)
);


ALTER TABLE public.purchase_orders OWNER TO okaynauto;

--
-- Name: purchase_orders_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.purchase_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.purchase_orders_id_seq OWNER TO okaynauto;

--
-- Name: purchase_orders_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.purchase_orders_id_seq OWNED BY public.purchase_orders.id;


--
-- Name: role_permissions; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.role_permissions (
    role character varying(20) NOT NULL,
    permission character varying(40) NOT NULL,
    level character varying(10) NOT NULL,
    updated_by bigint,
    updated_at timestamp(0) without time zone
);


ALTER TABLE public.role_permissions OWNER TO okaynauto;

--
-- Name: sale_items; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.sale_items (
    id bigint NOT NULL,
    sale_id bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity integer NOT NULL,
    unit_price numeric(12,2) NOT NULL,
    unit_cost numeric(12,2) NOT NULL,
    released integer NOT NULL,
    CONSTRAINT sale_items_amounts CHECK (((quantity > 0) AND (unit_price >= (0)::numeric) AND (unit_cost >= (0)::numeric) AND (released <= quantity)))
);


ALTER TABLE public.sale_items OWNER TO okaynauto;

--
-- Name: sale_items_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.sale_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.sale_items_id_seq OWNER TO okaynauto;

--
-- Name: sale_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.sale_items_id_seq OWNED BY public.sale_items.id;


--
-- Name: sale_releases; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.sale_releases (
    id bigint NOT NULL,
    sale_id bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity integer NOT NULL,
    released_at timestamp(0) without time zone NOT NULL,
    released_by bigint NOT NULL,
    CONSTRAINT sale_releases_quantity CHECK ((quantity > 0))
);


ALTER TABLE public.sale_releases OWNER TO okaynauto;

--
-- Name: sale_releases_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.sale_releases_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.sale_releases_id_seq OWNER TO okaynauto;

--
-- Name: sale_releases_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.sale_releases_id_seq OWNED BY public.sale_releases.id;


--
-- Name: sale_return_items; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.sale_return_items (
    id bigint NOT NULL,
    sale_return_id bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity integer NOT NULL,
    condition character varying(10) NOT NULL,
    resolution character varying(10) NOT NULL,
    CONSTRAINT sale_return_items_values CHECK (((quantity > 0) AND ((condition)::text = ANY ((ARRAY['sellable'::character varying, 'damaged'::character varying])::text[])) AND ((resolution)::text = ANY ((ARRAY['refund'::character varying, 'exchange'::character varying])::text[]))))
);


ALTER TABLE public.sale_return_items OWNER TO okaynauto;

--
-- Name: sale_return_items_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.sale_return_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.sale_return_items_id_seq OWNER TO okaynauto;

--
-- Name: sale_return_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.sale_return_items_id_seq OWNED BY public.sale_return_items.id;


--
-- Name: sale_returns; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.sale_returns (
    id bigint NOT NULL,
    sale_id bigint NOT NULL,
    returned_at timestamp(0) without time zone NOT NULL,
    processed_by bigint NOT NULL,
    reason character varying(255) NOT NULL,
    owner_approved boolean DEFAULT false NOT NULL
);


ALTER TABLE public.sale_returns OWNER TO okaynauto;

--
-- Name: sale_returns_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.sale_returns_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.sale_returns_id_seq OWNER TO okaynauto;

--
-- Name: sale_returns_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.sale_returns_id_seq OWNED BY public.sale_returns.id;


--
-- Name: sales_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.sales_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.sales_id_seq OWNER TO okaynauto;

--
-- Name: sales_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.sales_id_seq OWNED BY public.sales.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


ALTER TABLE public.sessions OWNER TO okaynauto;

--
-- Name: settings; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.settings (
    section character varying(20) NOT NULL,
    "values" jsonb NOT NULL,
    updated_by bigint,
    updated_at timestamp(0) without time zone
);


ALTER TABLE public.settings OWNER TO okaynauto;

--
-- Name: sign_in_attempts; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.sign_in_attempts (
    id bigint NOT NULL,
    user_id bigint,
    username character varying(50) NOT NULL,
    result character varying(20) NOT NULL,
    ip character varying(45),
    device character varying(80),
    at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.sign_in_attempts OWNER TO okaynauto;

--
-- Name: sign_in_attempts_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.sign_in_attempts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.sign_in_attempts_id_seq OWNER TO okaynauto;

--
-- Name: sign_in_attempts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.sign_in_attempts_id_seq OWNED BY public.sign_in_attempts.id;


--
-- Name: statement_corrections; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.statement_corrections (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    month character(7) NOT NULL,
    statement_number character varying(30) NOT NULL,
    correction character varying(500) NOT NULL,
    reason character varying(255) NOT NULL,
    corrected_by bigint NOT NULL,
    corrected_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


ALTER TABLE public.statement_corrections OWNER TO okaynauto;

--
-- Name: statement_corrections_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.statement_corrections_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.statement_corrections_id_seq OWNER TO okaynauto;

--
-- Name: statement_corrections_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.statement_corrections_id_seq OWNED BY public.statement_corrections.id;


--
-- Name: stock_alerts; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.stock_alerts (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    stock_movement_id bigint,
    stock integer NOT NULL,
    low_stock_level integer NOT NULL,
    raised_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    resolved_at timestamp(0) without time zone
);


ALTER TABLE public.stock_alerts OWNER TO okaynauto;

--
-- Name: stock_alerts_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.stock_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.stock_alerts_id_seq OWNER TO okaynauto;

--
-- Name: stock_alerts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.stock_alerts_id_seq OWNED BY public.stock_alerts.id;


--
-- Name: stock_count_lines; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.stock_count_lines (
    id bigint NOT NULL,
    stock_count_id bigint NOT NULL,
    product_id bigint NOT NULL,
    recorded integer NOT NULL,
    counted integer,
    unit_cost numeric(12,2) NOT NULL
);


ALTER TABLE public.stock_count_lines OWNER TO okaynauto;

--
-- Name: stock_count_lines_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.stock_count_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.stock_count_lines_id_seq OWNER TO okaynauto;

--
-- Name: stock_count_lines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.stock_count_lines_id_seq OWNED BY public.stock_count_lines.id;


--
-- Name: stock_counts; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.stock_counts (
    id bigint NOT NULL,
    date date NOT NULL,
    scope character varying(120) NOT NULL,
    counted_by bigint NOT NULL,
    status character varying(20) NOT NULL,
    started_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    notes character varying(255)
);


ALTER TABLE public.stock_counts OWNER TO okaynauto;

--
-- Name: stock_counts_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.stock_counts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.stock_counts_id_seq OWNER TO okaynauto;

--
-- Name: stock_counts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.stock_counts_id_seq OWNED BY public.stock_counts.id;


--
-- Name: stock_movements; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.stock_movements (
    id bigint NOT NULL,
    product_id bigint NOT NULL,
    at timestamp(0) without time zone NOT NULL,
    type character varying(20) NOT NULL,
    source character varying(40) NOT NULL,
    reference character varying(40) NOT NULL,
    quantity integer NOT NULL,
    unit_cost numeric(12,2),
    notes character varying(255),
    user_id bigint,
    CONSTRAINT stock_movements_quantity_not_zero CHECK ((quantity <> 0))
);


ALTER TABLE public.stock_movements OWNER TO okaynauto;

--
-- Name: stock_movements_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.stock_movements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.stock_movements_id_seq OWNER TO okaynauto;

--
-- Name: stock_movements_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.stock_movements_id_seq OWNED BY public.stock_movements.id;


--
-- Name: supplier_agents; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.supplier_agents (
    id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    name character varying(80) NOT NULL,
    role character varying(60),
    phone character varying(30),
    messenger character varying(80),
    is_primary boolean DEFAULT false NOT NULL,
    "position" smallint DEFAULT '0'::smallint NOT NULL
);


ALTER TABLE public.supplier_agents OWNER TO okaynauto;

--
-- Name: supplier_agents_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.supplier_agents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.supplier_agents_id_seq OWNER TO okaynauto;

--
-- Name: supplier_agents_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.supplier_agents_id_seq OWNED BY public.supplier_agents.id;


--
-- Name: supplier_invoices; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.supplier_invoices (
    id bigint NOT NULL,
    delivery_id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    invoice character varying(40) NOT NULL,
    invoice_date date NOT NULL,
    amount numeric(12,2) NOT NULL,
    adjustment_note character varying(120),
    CONSTRAINT supplier_invoices_amount CHECK ((amount >= (0)::numeric))
);


ALTER TABLE public.supplier_invoices OWNER TO okaynauto;

--
-- Name: supplier_invoices_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.supplier_invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.supplier_invoices_id_seq OWNER TO okaynauto;

--
-- Name: supplier_invoices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.supplier_invoices_id_seq OWNED BY public.supplier_invoices.id;


--
-- Name: supplier_payments; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.supplier_payments (
    id bigint NOT NULL,
    supplier_invoice_id bigint NOT NULL,
    paid_on date NOT NULL,
    amount numeric(12,2) NOT NULL,
    method character varying(20) NOT NULL,
    reference character varying(40) NOT NULL,
    note character varying(255),
    recorded_by bigint NOT NULL,
    recorded_at timestamp(0) without time zone NOT NULL,
    status character varying(10) DEFAULT 'posted'::character varying NOT NULL,
    voided_at timestamp(0) without time zone,
    voided_by bigint,
    void_reason character varying(255),
    CONSTRAINT supplier_payments_amount CHECK ((amount > (0)::numeric)),
    CONSTRAINT supplier_payments_status CHECK ((((status)::text = ANY ((ARRAY['posted'::character varying, 'voided'::character varying])::text[])) AND (((status)::text = 'posted'::text) OR ((voided_at IS NOT NULL) AND (void_reason IS NOT NULL)))))
);


ALTER TABLE public.supplier_payments OWNER TO okaynauto;

--
-- Name: supplier_payments_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.supplier_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.supplier_payments_id_seq OWNER TO okaynauto;

--
-- Name: supplier_payments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.supplier_payments_id_seq OWNED BY public.supplier_payments.id;


--
-- Name: supplier_products; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.supplier_products (
    supplier_id bigint NOT NULL,
    product_id bigint NOT NULL,
    quoted_cost numeric(12,2),
    quoted_on date,
    removed_at timestamp(0) without time zone,
    updated_by bigint,
    updated_at timestamp(0) without time zone
);


ALTER TABLE public.supplier_products OWNER TO okaynauto;

--
-- Name: TABLE supplier_products; Type: COMMENT; Schema: public; Owner: okaynauto
--

COMMENT ON TABLE public.supplier_products IS 'What each supplier sells: listed with no cost (supplier_product_link), with a quote, or taken off the list (removed_at). Delivered costs come from deliveries.';


--
-- Name: supplier_return_lines; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.supplier_return_lines (
    id bigint NOT NULL,
    supplier_return_id bigint NOT NULL,
    product_id bigint NOT NULL,
    quantity integer NOT NULL,
    unit_cost numeric(12,2) NOT NULL,
    CONSTRAINT supplier_return_lines_positive CHECK ((quantity > 0))
);


ALTER TABLE public.supplier_return_lines OWNER TO okaynauto;

--
-- Name: supplier_return_lines_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.supplier_return_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.supplier_return_lines_id_seq OWNER TO okaynauto;

--
-- Name: supplier_return_lines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.supplier_return_lines_id_seq OWNED BY public.supplier_return_lines.id;


--
-- Name: supplier_returns; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.supplier_returns (
    id bigint NOT NULL,
    delivery_id bigint NOT NULL,
    returned_at timestamp(0) without time zone NOT NULL,
    returned_by bigint NOT NULL,
    resolution character varying(12) NOT NULL,
    reason character varying(255) NOT NULL,
    replaced_at timestamp(0) without time zone,
    replaced_by bigint,
    CONSTRAINT supplier_returns_resolution CHECK ((((resolution)::text = ANY ((ARRAY['replacement'::character varying, 'credit'::character varying])::text[])) AND ((replaced_at IS NULL) OR ((resolution)::text = 'replacement'::text))))
);


ALTER TABLE public.supplier_returns OWNER TO okaynauto;

--
-- Name: supplier_returns_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.supplier_returns_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.supplier_returns_id_seq OWNER TO okaynauto;

--
-- Name: supplier_returns_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.supplier_returns_id_seq OWNED BY public.supplier_returns.id;


--
-- Name: suppliers; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.suppliers (
    id bigint NOT NULL,
    code character varying(10) NOT NULL,
    name character varying(120) NOT NULL,
    payment_term character varying(10) NOT NULL,
    status character varying(10) NOT NULL,
    phone character varying(30) NOT NULL,
    email character varying(120),
    address character varying(255),
    tin character varying(20),
    since date NOT NULL,
    notes character varying(500),
    created_by bigint,
    updated_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


ALTER TABLE public.suppliers OWNER TO okaynauto;

--
-- Name: suppliers_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.suppliers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.suppliers_id_seq OWNER TO okaynauto;

--
-- Name: suppliers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.suppliers_id_seq OWNED BY public.suppliers.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: okaynauto
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(80) NOT NULL,
    username character varying(30) NOT NULL,
    role character varying(20) NOT NULL,
    status character varying(10) DEFAULT 'active'::character varying NOT NULL,
    phone character varying(30),
    email character varying(120),
    notes character varying(500),
    password character varying(255) NOT NULL,
    must_change_password boolean DEFAULT false NOT NULL,
    password_changed_at timestamp(0) without time zone,
    failed_attempts smallint DEFAULT '0'::smallint NOT NULL,
    locked_at timestamp(0) without time zone,
    deactivated_at timestamp(0) without time zone,
    deactivated_by bigint,
    deactivation_reason character varying(255),
    last_login_at timestamp(0) without time zone,
    last_login_device character varying(80),
    created_by bigint,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


ALTER TABLE public.users OWNER TO okaynauto;

--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: okaynauto
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.users_id_seq OWNER TO okaynauto;

--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: okaynauto
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: audit_logs id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET DEFAULT nextval('public.audit_logs_id_seq'::regclass);


--
-- Name: backup_restores id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backup_restores ALTER COLUMN id SET DEFAULT nextval('public.backup_restores_id_seq'::regclass);


--
-- Name: backups id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backups ALTER COLUMN id SET DEFAULT nextval('public.backups_id_seq'::regclass);


--
-- Name: categories id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.categories ALTER COLUMN id SET DEFAULT nextval('public.categories_id_seq'::regclass);


--
-- Name: customer_payment_corrections id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payment_corrections ALTER COLUMN id SET DEFAULT nextval('public.customer_payment_corrections_id_seq'::regclass);


--
-- Name: customer_payments id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payments ALTER COLUMN id SET DEFAULT nextval('public.customer_payments_id_seq'::regclass);


--
-- Name: customer_refunds id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_refunds ALTER COLUMN id SET DEFAULT nextval('public.customer_refunds_id_seq'::regclass);


--
-- Name: customers id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customers ALTER COLUMN id SET DEFAULT nextval('public.customers_id_seq'::regclass);


--
-- Name: deliveries id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.deliveries ALTER COLUMN id SET DEFAULT nextval('public.deliveries_id_seq'::regclass);


--
-- Name: delivery_lines id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.delivery_lines ALTER COLUMN id SET DEFAULT nextval('public.delivery_lines_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: product_conversions id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.product_conversions ALTER COLUMN id SET DEFAULT nextval('public.product_conversions_id_seq'::regclass);


--
-- Name: product_prices id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.product_prices ALTER COLUMN id SET DEFAULT nextval('public.product_prices_id_seq'::regclass);


--
-- Name: products id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.products ALTER COLUMN id SET DEFAULT nextval('public.products_id_seq'::regclass);


--
-- Name: purchase_order_lines id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_order_lines ALTER COLUMN id SET DEFAULT nextval('public.purchase_order_lines_id_seq'::regclass);


--
-- Name: purchase_orders id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_orders ALTER COLUMN id SET DEFAULT nextval('public.purchase_orders_id_seq'::regclass);


--
-- Name: sale_items id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_items ALTER COLUMN id SET DEFAULT nextval('public.sale_items_id_seq'::regclass);


--
-- Name: sale_releases id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_releases ALTER COLUMN id SET DEFAULT nextval('public.sale_releases_id_seq'::regclass);


--
-- Name: sale_return_items id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_return_items ALTER COLUMN id SET DEFAULT nextval('public.sale_return_items_id_seq'::regclass);


--
-- Name: sale_returns id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_returns ALTER COLUMN id SET DEFAULT nextval('public.sale_returns_id_seq'::regclass);


--
-- Name: sales id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sales ALTER COLUMN id SET DEFAULT nextval('public.sales_id_seq'::regclass);


--
-- Name: sign_in_attempts id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sign_in_attempts ALTER COLUMN id SET DEFAULT nextval('public.sign_in_attempts_id_seq'::regclass);


--
-- Name: statement_corrections id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.statement_corrections ALTER COLUMN id SET DEFAULT nextval('public.statement_corrections_id_seq'::regclass);


--
-- Name: stock_alerts id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_alerts ALTER COLUMN id SET DEFAULT nextval('public.stock_alerts_id_seq'::regclass);


--
-- Name: stock_count_lines id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_count_lines ALTER COLUMN id SET DEFAULT nextval('public.stock_count_lines_id_seq'::regclass);


--
-- Name: stock_counts id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_counts ALTER COLUMN id SET DEFAULT nextval('public.stock_counts_id_seq'::regclass);


--
-- Name: stock_movements id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_movements ALTER COLUMN id SET DEFAULT nextval('public.stock_movements_id_seq'::regclass);


--
-- Name: supplier_agents id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_agents ALTER COLUMN id SET DEFAULT nextval('public.supplier_agents_id_seq'::regclass);


--
-- Name: supplier_invoices id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_invoices ALTER COLUMN id SET DEFAULT nextval('public.supplier_invoices_id_seq'::regclass);


--
-- Name: supplier_payments id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_payments ALTER COLUMN id SET DEFAULT nextval('public.supplier_payments_id_seq'::regclass);


--
-- Name: supplier_return_lines id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_return_lines ALTER COLUMN id SET DEFAULT nextval('public.supplier_return_lines_id_seq'::regclass);


--
-- Name: supplier_returns id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_returns ALTER COLUMN id SET DEFAULT nextval('public.supplier_returns_id_seq'::regclass);


--
-- Name: suppliers id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.suppliers ALTER COLUMN id SET DEFAULT nextval('public.suppliers_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: audit_logs audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id);


--
-- Name: backup_restores backup_restores_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backup_restores
    ADD CONSTRAINT backup_restores_pkey PRIMARY KEY (id);


--
-- Name: backup_schedule backup_schedule_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backup_schedule
    ADD CONSTRAINT backup_schedule_pkey PRIMARY KEY (id);


--
-- Name: backups backups_file_name_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backups
    ADD CONSTRAINT backups_file_name_unique UNIQUE (file_name);


--
-- Name: backups backups_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backups
    ADD CONSTRAINT backups_pkey PRIMARY KEY (id);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: categories categories_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_pkey PRIMARY KEY (id);


--
-- Name: customer_payment_corrections customer_payment_corrections_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payment_corrections
    ADD CONSTRAINT customer_payment_corrections_pkey PRIMARY KEY (id);


--
-- Name: customer_payments customer_payments_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payments
    ADD CONSTRAINT customer_payments_pkey PRIMARY KEY (id);


--
-- Name: customer_refunds customer_refunds_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_refunds
    ADD CONSTRAINT customer_refunds_pkey PRIMARY KEY (id);


--
-- Name: customers customers_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customers
    ADD CONSTRAINT customers_pkey PRIMARY KEY (id);


--
-- Name: deliveries deliveries_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_pkey PRIMARY KEY (id);


--
-- Name: delivery_lines delivery_lines_delivery_id_product_id_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.delivery_lines
    ADD CONSTRAINT delivery_lines_delivery_id_product_id_unique UNIQUE (delivery_id, product_id);


--
-- Name: delivery_lines delivery_lines_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.delivery_lines
    ADD CONSTRAINT delivery_lines_pkey PRIMARY KEY (id);


--
-- Name: document_sequences document_sequences_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.document_sequences
    ADD CONSTRAINT document_sequences_pkey PRIMARY KEY (prefix);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: product_conversions product_conversions_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.product_conversions
    ADD CONSTRAINT product_conversions_pkey PRIMARY KEY (id);


--
-- Name: product_prices product_prices_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.product_prices
    ADD CONSTRAINT product_prices_pkey PRIMARY KEY (id);


--
-- Name: products products_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_pkey PRIMARY KEY (id);


--
-- Name: purchase_order_lines purchase_order_lines_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_order_lines
    ADD CONSTRAINT purchase_order_lines_pkey PRIMARY KEY (id);


--
-- Name: purchase_order_lines purchase_order_lines_purchase_order_id_product_id_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_order_lines
    ADD CONSTRAINT purchase_order_lines_purchase_order_id_product_id_unique UNIQUE (purchase_order_id, product_id);


--
-- Name: purchase_orders purchase_orders_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_pkey PRIMARY KEY (id);


--
-- Name: role_permissions role_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT role_permissions_pkey PRIMARY KEY (role, permission);


--
-- Name: sale_items sale_items_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_items
    ADD CONSTRAINT sale_items_pkey PRIMARY KEY (id);


--
-- Name: sale_items sale_items_sale_id_product_id_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_items
    ADD CONSTRAINT sale_items_sale_id_product_id_unique UNIQUE (sale_id, product_id);


--
-- Name: sale_releases sale_releases_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_releases
    ADD CONSTRAINT sale_releases_pkey PRIMARY KEY (id);


--
-- Name: sale_return_items sale_return_items_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_return_items
    ADD CONSTRAINT sale_return_items_pkey PRIMARY KEY (id);


--
-- Name: sale_return_items sale_return_items_sale_return_id_product_id_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_return_items
    ADD CONSTRAINT sale_return_items_sale_return_id_product_id_unique UNIQUE (sale_return_id, product_id);


--
-- Name: sale_returns sale_returns_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_returns
    ADD CONSTRAINT sale_returns_pkey PRIMARY KEY (id);


--
-- Name: sales sales_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sales
    ADD CONSTRAINT sales_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: settings settings_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.settings
    ADD CONSTRAINT settings_pkey PRIMARY KEY (section);


--
-- Name: sign_in_attempts sign_in_attempts_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sign_in_attempts
    ADD CONSTRAINT sign_in_attempts_pkey PRIMARY KEY (id);


--
-- Name: statement_corrections statement_corrections_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.statement_corrections
    ADD CONSTRAINT statement_corrections_pkey PRIMARY KEY (id);


--
-- Name: stock_alerts stock_alerts_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_alerts
    ADD CONSTRAINT stock_alerts_pkey PRIMARY KEY (id);


--
-- Name: stock_count_lines stock_count_lines_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_count_lines
    ADD CONSTRAINT stock_count_lines_pkey PRIMARY KEY (id);


--
-- Name: stock_counts stock_counts_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_counts
    ADD CONSTRAINT stock_counts_pkey PRIMARY KEY (id);


--
-- Name: stock_movements stock_movements_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_pkey PRIMARY KEY (id);


--
-- Name: supplier_agents supplier_agents_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_agents
    ADD CONSTRAINT supplier_agents_pkey PRIMARY KEY (id);


--
-- Name: supplier_invoices supplier_invoices_delivery_id_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_invoices
    ADD CONSTRAINT supplier_invoices_delivery_id_unique UNIQUE (delivery_id);


--
-- Name: supplier_invoices supplier_invoices_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_invoices
    ADD CONSTRAINT supplier_invoices_pkey PRIMARY KEY (id);


--
-- Name: supplier_payments supplier_payments_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_payments
    ADD CONSTRAINT supplier_payments_pkey PRIMARY KEY (id);


--
-- Name: supplier_products supplier_products_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_products
    ADD CONSTRAINT supplier_products_pkey PRIMARY KEY (supplier_id, product_id);


--
-- Name: supplier_return_lines supplier_return_lines_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_return_lines
    ADD CONSTRAINT supplier_return_lines_pkey PRIMARY KEY (id);


--
-- Name: supplier_return_lines supplier_return_lines_supplier_return_id_product_id_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_return_lines
    ADD CONSTRAINT supplier_return_lines_supplier_return_id_product_id_unique UNIQUE (supplier_return_id, product_id);


--
-- Name: supplier_returns supplier_returns_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_returns
    ADD CONSTRAINT supplier_returns_pkey PRIMARY KEY (id);


--
-- Name: suppliers suppliers_code_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_code_unique UNIQUE (code);


--
-- Name: suppliers suppliers_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_pkey PRIMARY KEY (id);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: users users_username_unique; Type: CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_username_unique UNIQUE (username);


--
-- Name: audit_logs_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX audit_logs_at_index ON public.audit_logs USING btree (at);


--
-- Name: audit_logs_reference_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX audit_logs_reference_index ON public.audit_logs USING btree (reference);


--
-- Name: audit_logs_user_id_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX audit_logs_user_id_at_index ON public.audit_logs USING btree (user_id, at);


--
-- Name: backup_restores_started_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX backup_restores_started_at_index ON public.backup_restores USING btree (started_at);


--
-- Name: backups_started_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX backups_started_at_index ON public.backups USING btree (started_at);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: categories_name_unique; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE UNIQUE INDEX categories_name_unique ON public.categories USING btree (lower((name)::text));


--
-- Name: customer_payment_corrections_customer_payment_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX customer_payment_corrections_customer_payment_id_index ON public.customer_payment_corrections USING btree (customer_payment_id);


--
-- Name: customer_payments_customer_id_paid_on_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX customer_payments_customer_id_paid_on_index ON public.customer_payments USING btree (customer_id, paid_on);


--
-- Name: customer_payments_customer_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX customer_payments_customer_index ON public.customer_payments USING btree (customer_id, paid_on);


--
-- Name: customer_refunds_customer_id_refunded_on_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX customer_refunds_customer_id_refunded_on_index ON public.customer_refunds USING btree (customer_id, refunded_on);


--
-- Name: customers_name_unique; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE UNIQUE INDEX customers_name_unique ON public.customers USING btree (lower((name)::text));


--
-- Name: deliveries_purchase_order_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX deliveries_purchase_order_id_index ON public.deliveries USING btree (purchase_order_id);


--
-- Name: deliveries_received_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX deliveries_received_at_index ON public.deliveries USING btree (received_at);


--
-- Name: failed_jobs_connection_queue_failed_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: product_prices_product_id_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX product_prices_product_id_at_index ON public.product_prices USING btree (product_id, at);


--
-- Name: products_category_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX products_category_id_index ON public.products USING btree (category_id);


--
-- Name: products_sku_unique; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE UNIQUE INDEX products_sku_unique ON public.products USING btree (lower((sku)::text));


--
-- Name: purchase_orders_supplier_id_date_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX purchase_orders_supplier_id_date_index ON public.purchase_orders USING btree (supplier_id, date);


--
-- Name: sale_items_pending_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sale_items_pending_index ON public.sale_items USING btree (sale_id) INCLUDE (quantity, released) WHERE (released < quantity);


--
-- Name: sale_items_product_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sale_items_product_id_index ON public.sale_items USING btree (product_id);


--
-- Name: sale_items_totals_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sale_items_totals_index ON public.sale_items USING btree (sale_id) INCLUDE (quantity, unit_price, unit_cost, product_id);


--
-- Name: sale_releases_sale_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sale_releases_sale_id_index ON public.sale_releases USING btree (sale_id);


--
-- Name: sale_returns_returned_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sale_returns_returned_at_index ON public.sale_returns USING btree (returned_at);


--
-- Name: sale_returns_sale_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sale_returns_sale_id_index ON public.sale_returns USING btree (sale_id);


--
-- Name: sales_cancel_waiting_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sales_cancel_waiting_index ON public.sales USING btree (id) WHERE ((cancel_requested_at IS NOT NULL) AND (cancel_decided_at IS NULL));


--
-- Name: sales_credit_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sales_credit_index ON public.sales USING btree (sold_at, id) WHERE ((payment_type)::text = 'credit'::text);


--
-- Name: sales_customer_id_sold_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sales_customer_id_sold_at_index ON public.sales USING btree (customer_id, sold_at);


--
-- Name: sales_sold_at_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sales_sold_at_id_index ON public.sales USING btree (sold_at DESC, id DESC);


--
-- Name: sales_sold_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sales_sold_at_index ON public.sales USING btree (sold_at);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: sign_in_attempts_user_id_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX sign_in_attempts_user_id_at_index ON public.sign_in_attempts USING btree (user_id, at);


--
-- Name: statement_corrections_customer_id_month_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX statement_corrections_customer_id_month_index ON public.statement_corrections USING btree (customer_id, month);


--
-- Name: stock_alerts_one_open; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE UNIQUE INDEX stock_alerts_one_open ON public.stock_alerts USING btree (product_id) WHERE (resolved_at IS NULL);


--
-- Name: stock_alerts_product_id_resolved_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX stock_alerts_product_id_resolved_at_index ON public.stock_alerts USING btree (product_id, resolved_at);


--
-- Name: stock_movements_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX stock_movements_at_index ON public.stock_movements USING btree (at);


--
-- Name: stock_movements_product_id_at_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX stock_movements_product_id_at_index ON public.stock_movements USING btree (product_id, at);


--
-- Name: stock_movements_reference_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX stock_movements_reference_index ON public.stock_movements USING btree (reference);


--
-- Name: supplier_invoices_number_unique; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE UNIQUE INDEX supplier_invoices_number_unique ON public.supplier_invoices USING btree (supplier_id, lower((invoice)::text));


--
-- Name: supplier_invoices_supplier_id_invoice_date_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX supplier_invoices_supplier_id_invoice_date_index ON public.supplier_invoices USING btree (supplier_id, invoice_date);


--
-- Name: supplier_payments_supplier_invoice_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX supplier_payments_supplier_invoice_id_index ON public.supplier_payments USING btree (supplier_invoice_id);


--
-- Name: supplier_returns_delivery_id_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX supplier_returns_delivery_id_index ON public.supplier_returns USING btree (delivery_id);


--
-- Name: users_role_status_index; Type: INDEX; Schema: public; Owner: okaynauto
--

CREATE INDEX users_role_status_index ON public.users USING btree (role, status);


--
-- Name: audit_logs audit_logs_read_only; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER audit_logs_read_only BEFORE DELETE OR UPDATE ON public.audit_logs FOR EACH ROW EXECUTE FUNCTION public.audit_logs_read_only();


--
-- Name: customer_payments customer_payment_guard; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER customer_payment_guard BEFORE INSERT OR UPDATE ON public.customer_payments FOR EACH ROW EXECUTE FUNCTION public.payment_guard('OR');


--
-- Name: customer_payments customer_payments_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER customer_payments_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.customer_payments FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: customers customers_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER customers_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.customers FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: deliveries delivery_guard; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER delivery_guard BEFORE INSERT OR UPDATE ON public.deliveries FOR EACH ROW EXECUTE FUNCTION public.delivery_guard();


--
-- Name: products products_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER products_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.products FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: role_permissions role_permissions_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER role_permissions_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.role_permissions FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: sales sale_guard; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER sale_guard BEFORE INSERT OR UPDATE ON public.sales FOR EACH ROW EXECUTE FUNCTION public.sale_guard();


--
-- Name: sale_items sale_items_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER sale_items_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.sale_items FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: sale_items sale_items_totals; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER sale_items_totals AFTER INSERT OR DELETE OR UPDATE OF sale_id, quantity, unit_price, unit_cost ON public.sale_items FOR EACH ROW EXECUTE FUNCTION public.sale_items_totals();


--
-- Name: sales sales_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER sales_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.sales FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: settings settings_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER settings_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.settings FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: stock_movements stock_movement_apply; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER stock_movement_apply AFTER INSERT ON public.stock_movements FOR EACH ROW EXECUTE FUNCTION public.stock_movement_apply();


--
-- Name: stock_movements stock_movement_fill; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER stock_movement_fill BEFORE INSERT ON public.stock_movements FOR EACH ROW EXECUTE FUNCTION public.stock_movement_fill();


--
-- Name: stock_movements stock_movements_read_only; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER stock_movements_read_only BEFORE DELETE OR UPDATE ON public.stock_movements FOR EACH ROW EXECUTE FUNCTION public.stock_movements_read_only();


--
-- Name: supplier_invoices supplier_invoices_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER supplier_invoices_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.supplier_invoices FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: supplier_payments supplier_payment_guard; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER supplier_payment_guard BEFORE INSERT OR UPDATE ON public.supplier_payments FOR EACH ROW EXECUTE FUNCTION public.payment_guard('PAY');


--
-- Name: supplier_payments supplier_payments_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER supplier_payments_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.supplier_payments FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: users users_audit_direct; Type: TRIGGER; Schema: public; Owner: okaynauto
--

CREATE TRIGGER users_audit_direct AFTER INSERT OR DELETE OR UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION public.audit_direct_change();


--
-- Name: audit_logs audit_logs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id);


--
-- Name: backup_restores backup_restores_backup_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backup_restores
    ADD CONSTRAINT backup_restores_backup_id_foreign FOREIGN KEY (backup_id) REFERENCES public.backups(id) ON DELETE SET NULL;


--
-- Name: backup_restores backup_restores_restored_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backup_restores
    ADD CONSTRAINT backup_restores_restored_by_foreign FOREIGN KEY (restored_by) REFERENCES public.users(id);


--
-- Name: backup_restores backup_restores_safety_backup_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backup_restores
    ADD CONSTRAINT backup_restores_safety_backup_id_foreign FOREIGN KEY (safety_backup_id) REFERENCES public.backups(id) ON DELETE SET NULL;


--
-- Name: backup_schedule backup_schedule_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backup_schedule
    ADD CONSTRAINT backup_schedule_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES public.users(id);


--
-- Name: backups backups_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.backups
    ADD CONSTRAINT backups_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id);


--
-- Name: categories categories_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id);


--
-- Name: customer_payment_corrections customer_payment_corrections_corrected_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payment_corrections
    ADD CONSTRAINT customer_payment_corrections_corrected_by_foreign FOREIGN KEY (corrected_by) REFERENCES public.users(id);


--
-- Name: customer_payment_corrections customer_payment_corrections_customer_payment_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payment_corrections
    ADD CONSTRAINT customer_payment_corrections_customer_payment_id_foreign FOREIGN KEY (customer_payment_id) REFERENCES public.customer_payments(id);


--
-- Name: customer_payments customer_payments_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payments
    ADD CONSTRAINT customer_payments_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id);


--
-- Name: customer_payments customer_payments_received_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payments
    ADD CONSTRAINT customer_payments_received_by_foreign FOREIGN KEY (received_by) REFERENCES public.users(id);


--
-- Name: customer_payments customer_payments_voided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_payments
    ADD CONSTRAINT customer_payments_voided_by_foreign FOREIGN KEY (voided_by) REFERENCES public.users(id);


--
-- Name: customer_refunds customer_refunds_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_refunds
    ADD CONSTRAINT customer_refunds_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id);


--
-- Name: customer_refunds customer_refunds_refunded_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customer_refunds
    ADD CONSTRAINT customer_refunds_refunded_by_foreign FOREIGN KEY (refunded_by) REFERENCES public.users(id);


--
-- Name: customers customers_added_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customers
    ADD CONSTRAINT customers_added_by_foreign FOREIGN KEY (added_by) REFERENCES public.users(id);


--
-- Name: customers customers_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customers
    ADD CONSTRAINT customers_approved_by_foreign FOREIGN KEY (approved_by) REFERENCES public.users(id);


--
-- Name: customers customers_credit_exception_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.customers
    ADD CONSTRAINT customers_credit_exception_by_foreign FOREIGN KEY (credit_exception_by) REFERENCES public.users(id);


--
-- Name: deliveries deliveries_purchase_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_purchase_order_id_foreign FOREIGN KEY (purchase_order_id) REFERENCES public.purchase_orders(id);


--
-- Name: deliveries deliveries_received_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.deliveries
    ADD CONSTRAINT deliveries_received_by_foreign FOREIGN KEY (received_by) REFERENCES public.users(id);


--
-- Name: delivery_lines delivery_lines_delivery_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.delivery_lines
    ADD CONSTRAINT delivery_lines_delivery_id_foreign FOREIGN KEY (delivery_id) REFERENCES public.deliveries(id);


--
-- Name: delivery_lines delivery_lines_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.delivery_lines
    ADD CONSTRAINT delivery_lines_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: product_conversions product_conversions_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.product_conversions
    ADD CONSTRAINT product_conversions_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: product_prices product_prices_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.product_prices
    ADD CONSTRAINT product_prices_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: product_prices product_prices_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.product_prices
    ADD CONSTRAINT product_prices_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id);


--
-- Name: products products_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_category_id_foreign FOREIGN KEY (category_id) REFERENCES public.categories(id);


--
-- Name: products products_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id);


--
-- Name: products products_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES public.users(id);


--
-- Name: purchase_order_lines purchase_order_lines_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_order_lines
    ADD CONSTRAINT purchase_order_lines_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: purchase_order_lines purchase_order_lines_purchase_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_order_lines
    ADD CONSTRAINT purchase_order_lines_purchase_order_id_foreign FOREIGN KEY (purchase_order_id) REFERENCES public.purchase_orders(id);


--
-- Name: purchase_orders purchase_orders_cancelled_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_cancelled_by_foreign FOREIGN KEY (cancelled_by) REFERENCES public.users(id);


--
-- Name: purchase_orders purchase_orders_ordered_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_ordered_by_foreign FOREIGN KEY (ordered_by) REFERENCES public.users(id);


--
-- Name: purchase_orders purchase_orders_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.purchase_orders
    ADD CONSTRAINT purchase_orders_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id);


--
-- Name: role_permissions role_permissions_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT role_permissions_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES public.users(id);


--
-- Name: sale_items sale_items_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_items
    ADD CONSTRAINT sale_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: sale_items sale_items_sale_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_items
    ADD CONSTRAINT sale_items_sale_id_foreign FOREIGN KEY (sale_id) REFERENCES public.sales(id);


--
-- Name: sale_releases sale_releases_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_releases
    ADD CONSTRAINT sale_releases_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: sale_releases sale_releases_released_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_releases
    ADD CONSTRAINT sale_releases_released_by_foreign FOREIGN KEY (released_by) REFERENCES public.users(id);


--
-- Name: sale_releases sale_releases_sale_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_releases
    ADD CONSTRAINT sale_releases_sale_id_foreign FOREIGN KEY (sale_id) REFERENCES public.sales(id);


--
-- Name: sale_return_items sale_return_items_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_return_items
    ADD CONSTRAINT sale_return_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: sale_return_items sale_return_items_sale_return_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_return_items
    ADD CONSTRAINT sale_return_items_sale_return_id_foreign FOREIGN KEY (sale_return_id) REFERENCES public.sale_returns(id);


--
-- Name: sale_returns sale_returns_processed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_returns
    ADD CONSTRAINT sale_returns_processed_by_foreign FOREIGN KEY (processed_by) REFERENCES public.users(id);


--
-- Name: sale_returns sale_returns_sale_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sale_returns
    ADD CONSTRAINT sale_returns_sale_id_foreign FOREIGN KEY (sale_id) REFERENCES public.sales(id);


--
-- Name: sales sales_cancel_decided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sales
    ADD CONSTRAINT sales_cancel_decided_by_foreign FOREIGN KEY (cancel_decided_by) REFERENCES public.users(id);


--
-- Name: sales sales_cancel_requested_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sales
    ADD CONSTRAINT sales_cancel_requested_by_foreign FOREIGN KEY (cancel_requested_by) REFERENCES public.users(id);


--
-- Name: sales sales_cashier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sales
    ADD CONSTRAINT sales_cashier_id_foreign FOREIGN KEY (cashier_id) REFERENCES public.users(id);


--
-- Name: sales sales_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sales
    ADD CONSTRAINT sales_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id);


--
-- Name: sales sales_discount_approved_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sales
    ADD CONSTRAINT sales_discount_approved_by_foreign FOREIGN KEY (discount_approved_by) REFERENCES public.users(id);


--
-- Name: settings settings_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.settings
    ADD CONSTRAINT settings_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES public.users(id);


--
-- Name: sign_in_attempts sign_in_attempts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.sign_in_attempts
    ADD CONSTRAINT sign_in_attempts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id);


--
-- Name: statement_corrections statement_corrections_corrected_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.statement_corrections
    ADD CONSTRAINT statement_corrections_corrected_by_foreign FOREIGN KEY (corrected_by) REFERENCES public.users(id);


--
-- Name: statement_corrections statement_corrections_customer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.statement_corrections
    ADD CONSTRAINT statement_corrections_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES public.customers(id);


--
-- Name: stock_alerts stock_alerts_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_alerts
    ADD CONSTRAINT stock_alerts_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: stock_alerts stock_alerts_stock_movement_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_alerts
    ADD CONSTRAINT stock_alerts_stock_movement_id_foreign FOREIGN KEY (stock_movement_id) REFERENCES public.stock_movements(id);


--
-- Name: stock_count_lines stock_count_lines_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_count_lines
    ADD CONSTRAINT stock_count_lines_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: stock_count_lines stock_count_lines_stock_count_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_count_lines
    ADD CONSTRAINT stock_count_lines_stock_count_id_foreign FOREIGN KEY (stock_count_id) REFERENCES public.stock_counts(id);


--
-- Name: stock_counts stock_counts_counted_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_counts
    ADD CONSTRAINT stock_counts_counted_by_foreign FOREIGN KEY (counted_by) REFERENCES public.users(id);


--
-- Name: stock_movements stock_movements_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: stock_movements stock_movements_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.stock_movements
    ADD CONSTRAINT stock_movements_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id);


--
-- Name: supplier_agents supplier_agents_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_agents
    ADD CONSTRAINT supplier_agents_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id);


--
-- Name: supplier_invoices supplier_invoices_delivery_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_invoices
    ADD CONSTRAINT supplier_invoices_delivery_id_foreign FOREIGN KEY (delivery_id) REFERENCES public.deliveries(id);


--
-- Name: supplier_invoices supplier_invoices_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_invoices
    ADD CONSTRAINT supplier_invoices_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id);


--
-- Name: supplier_payments supplier_payments_recorded_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_payments
    ADD CONSTRAINT supplier_payments_recorded_by_foreign FOREIGN KEY (recorded_by) REFERENCES public.users(id);


--
-- Name: supplier_payments supplier_payments_supplier_invoice_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_payments
    ADD CONSTRAINT supplier_payments_supplier_invoice_id_foreign FOREIGN KEY (supplier_invoice_id) REFERENCES public.supplier_invoices(id);


--
-- Name: supplier_payments supplier_payments_voided_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_payments
    ADD CONSTRAINT supplier_payments_voided_by_foreign FOREIGN KEY (voided_by) REFERENCES public.users(id);


--
-- Name: supplier_products supplier_products_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_products
    ADD CONSTRAINT supplier_products_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: supplier_products supplier_products_supplier_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_products
    ADD CONSTRAINT supplier_products_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES public.suppliers(id);


--
-- Name: supplier_products supplier_products_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_products
    ADD CONSTRAINT supplier_products_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES public.users(id);


--
-- Name: supplier_return_lines supplier_return_lines_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_return_lines
    ADD CONSTRAINT supplier_return_lines_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id);


--
-- Name: supplier_return_lines supplier_return_lines_supplier_return_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_return_lines
    ADD CONSTRAINT supplier_return_lines_supplier_return_id_foreign FOREIGN KEY (supplier_return_id) REFERENCES public.supplier_returns(id);


--
-- Name: supplier_returns supplier_returns_delivery_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_returns
    ADD CONSTRAINT supplier_returns_delivery_id_foreign FOREIGN KEY (delivery_id) REFERENCES public.deliveries(id);


--
-- Name: supplier_returns supplier_returns_replaced_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_returns
    ADD CONSTRAINT supplier_returns_replaced_by_foreign FOREIGN KEY (replaced_by) REFERENCES public.users(id);


--
-- Name: supplier_returns supplier_returns_returned_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.supplier_returns
    ADD CONSTRAINT supplier_returns_returned_by_foreign FOREIGN KEY (returned_by) REFERENCES public.users(id);


--
-- Name: suppliers suppliers_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id);


--
-- Name: suppliers suppliers_updated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.suppliers
    ADD CONSTRAINT suppliers_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES public.users(id);


--
-- Name: users users_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id);


--
-- Name: users users_deactivated_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: okaynauto
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_deactivated_by_foreign FOREIGN KEY (deactivated_by) REFERENCES public.users(id);


--
-- Name: SCHEMA public; Type: ACL; Schema: -; Owner: pg_database_owner
--

REVOKE USAGE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO okn_app;
GRANT USAGE ON SCHEMA public TO okn_readonly;


--
-- Name: FUNCTION audit_direct_change(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.audit_direct_change() FROM PUBLIC;


--
-- Name: PROCEDURE audit_log_add(IN p_user_id bigint, IN p_module text, IN p_event text, IN p_action text, IN p_reference text, IN p_description text, IN p_changes jsonb, IN p_reason text, IN p_ip text, IN p_device text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.audit_log_add(IN p_user_id bigint, IN p_module text, IN p_event text, IN p_action text, IN p_reference text, IN p_description text, IN p_changes jsonb, IN p_reason text, IN p_ip text, IN p_device text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.audit_log_add(IN p_user_id bigint, IN p_module text, IN p_event text, IN p_action text, IN p_reference text, IN p_description text, IN p_changes jsonb, IN p_reason text, IN p_ip text, IN p_device text) TO okn_app;


--
-- Name: FUNCTION audit_logs_read_only(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.audit_logs_read_only() FROM PUBLIC;


--
-- Name: PROCEDURE backup_add(IN p_actor bigint, IN p_file_name text, IN p_folder text, IN p_type text, IN p_status text, IN p_size_bytes bigint, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone, IN p_usb_copied_at timestamp without time zone, IN p_error text, IN p_note text, INOUT p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.backup_add(IN p_actor bigint, IN p_file_name text, IN p_folder text, IN p_type text, IN p_status text, IN p_size_bytes bigint, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone, IN p_usb_copied_at timestamp without time zone, IN p_error text, IN p_note text, INOUT p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.backup_add(IN p_actor bigint, IN p_file_name text, IN p_folder text, IN p_type text, IN p_status text, IN p_size_bytes bigint, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone, IN p_usb_copied_at timestamp without time zone, IN p_error text, IN p_note text, INOUT p_id bigint) TO okn_owner;


--
-- Name: PROCEDURE backup_delete(IN p_actor bigint, IN p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.backup_delete(IN p_actor bigint, IN p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.backup_delete(IN p_actor bigint, IN p_id bigint) TO okn_owner;


--
-- Name: PROCEDURE backup_history_keep(IN p_actor bigint, IN p_backups jsonb, IN p_restores jsonb, IN p_audit jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.backup_history_keep(IN p_actor bigint, IN p_backups jsonb, IN p_restores jsonb, IN p_audit jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.backup_history_keep(IN p_actor bigint, IN p_backups jsonb, IN p_restores jsonb, IN p_audit jsonb) TO okn_owner;


--
-- Name: PROCEDURE backup_restore_add(IN p_actor bigint, IN p_backup_id bigint, IN p_file_name text, IN p_backup_taken_at timestamp without time zone, IN p_safety_backup_id bigint, IN p_reason text, IN p_status text, IN p_error text, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.backup_restore_add(IN p_actor bigint, IN p_backup_id bigint, IN p_file_name text, IN p_backup_taken_at timestamp without time zone, IN p_safety_backup_id bigint, IN p_reason text, IN p_status text, IN p_error text, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.backup_restore_add(IN p_actor bigint, IN p_backup_id bigint, IN p_file_name text, IN p_backup_taken_at timestamp without time zone, IN p_safety_backup_id bigint, IN p_reason text, IN p_status text, IN p_error text, IN p_started_at timestamp without time zone, IN p_finished_at timestamp without time zone) TO okn_owner;


--
-- Name: PROCEDURE backup_schedule_save(IN p_actor bigint, IN p_enabled boolean, IN p_run_at time without time zone, IN p_keep integer, IN p_location text, IN p_copy_to_usb boolean, IN p_usb_location text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.backup_schedule_save(IN p_actor bigint, IN p_enabled boolean, IN p_run_at time without time zone, IN p_keep integer, IN p_location text, IN p_copy_to_usb boolean, IN p_usb_location text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.backup_schedule_save(IN p_actor bigint, IN p_enabled boolean, IN p_run_at time without time zone, IN p_keep integer, IN p_location text, IN p_copy_to_usb boolean, IN p_usb_location text) TO okn_owner;


--
-- Name: PROCEDURE category_add(IN p_actor bigint, IN p_name text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.category_add(IN p_actor bigint, IN p_name text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.category_add(IN p_actor bigint, IN p_name text) TO okn_owner;
GRANT ALL ON PROCEDURE public.category_add(IN p_actor bigint, IN p_name text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.category_add(IN p_actor bigint, IN p_name text) TO okn_inventory_billing;


--
-- Name: FUNCTION credit_receipts(p_cutoff date); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.credit_receipts(p_cutoff date) FROM PUBLIC;
GRANT ALL ON FUNCTION public.credit_receipts(p_cutoff date) TO okn_app;
GRANT ALL ON FUNCTION public.credit_receipts(p_cutoff date) TO okn_readonly;


--
-- Name: PROCEDURE customer_add(IN p_actor bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text, IN p_approved_by bigint, INOUT p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.customer_add(IN p_actor bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text, IN p_approved_by bigint, INOUT p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.customer_add(IN p_actor bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text, IN p_approved_by bigint, INOUT p_id bigint) TO okn_owner;
GRANT ALL ON PROCEDURE public.customer_add(IN p_actor bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text, IN p_approved_by bigint, INOUT p_id bigint) TO okn_cashier;
GRANT ALL ON PROCEDURE public.customer_add(IN p_actor bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text, IN p_approved_by bigint, INOUT p_id bigint) TO okn_inventory_billing;


--
-- Name: PROCEDURE customer_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.customer_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.customer_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text) TO okn_owner;
GRANT ALL ON PROCEDURE public.customer_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.customer_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_contact_person text, IN p_phone text, IN p_address text, IN p_notes text) TO okn_inventory_billing;


--
-- Name: PROCEDURE customer_credit_exception_allow(IN p_actor bigint, IN p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.customer_credit_exception_allow(IN p_actor bigint, IN p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.customer_credit_exception_allow(IN p_actor bigint, IN p_id bigint) TO okn_owner;


--
-- Name: PROCEDURE customer_payment_add(IN p_actor bigint, IN p_id bigint, IN p_customer_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_notes text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.customer_payment_add(IN p_actor bigint, IN p_id bigint, IN p_customer_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_notes text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.customer_payment_add(IN p_actor bigint, IN p_id bigint, IN p_customer_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_notes text) TO okn_owner;
GRANT ALL ON PROCEDURE public.customer_payment_add(IN p_actor bigint, IN p_id bigint, IN p_customer_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_notes text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.customer_payment_add(IN p_actor bigint, IN p_id bigint, IN p_customer_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_notes text) TO okn_inventory_billing;


--
-- Name: PROCEDURE customer_payment_correct(IN p_actor bigint, IN p_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.customer_payment_correct(IN p_actor bigint, IN p_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.customer_payment_correct(IN p_actor bigint, IN p_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) TO okn_owner;
GRANT ALL ON PROCEDURE public.customer_payment_correct(IN p_actor bigint, IN p_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.customer_payment_correct(IN p_actor bigint, IN p_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) TO okn_inventory_billing;


--
-- Name: PROCEDURE customer_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.customer_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.customer_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_owner;
GRANT ALL ON PROCEDURE public.customer_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.customer_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_inventory_billing;


--
-- Name: PROCEDURE customer_refund_add(IN p_actor bigint, IN p_customer_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.customer_refund_add(IN p_actor bigint, IN p_customer_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.customer_refund_add(IN p_actor bigint, IN p_customer_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) TO okn_owner;
GRANT ALL ON PROCEDURE public.customer_refund_add(IN p_actor bigint, IN p_customer_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.customer_refund_add(IN p_actor bigint, IN p_customer_id bigint, IN p_amount numeric, IN p_method text, IN p_reference_no text, IN p_reason text) TO okn_inventory_billing;


--
-- Name: PROCEDURE delivery_add(IN p_actor bigint, IN p_id bigint, IN p_order_id bigint, IN p_received_at timestamp without time zone, IN p_notes text, IN p_lines jsonb, IN p_invoice text, IN p_invoice_date date, IN p_invoice_amount numeric, IN p_adjustment_note text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.delivery_add(IN p_actor bigint, IN p_id bigint, IN p_order_id bigint, IN p_received_at timestamp without time zone, IN p_notes text, IN p_lines jsonb, IN p_invoice text, IN p_invoice_date date, IN p_invoice_amount numeric, IN p_adjustment_note text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.delivery_add(IN p_actor bigint, IN p_id bigint, IN p_order_id bigint, IN p_received_at timestamp without time zone, IN p_notes text, IN p_lines jsonb, IN p_invoice text, IN p_invoice_date date, IN p_invoice_amount numeric, IN p_adjustment_note text) TO okn_owner;
GRANT ALL ON PROCEDURE public.delivery_add(IN p_actor bigint, IN p_id bigint, IN p_order_id bigint, IN p_received_at timestamp without time zone, IN p_notes text, IN p_lines jsonb, IN p_invoice text, IN p_invoice_date date, IN p_invoice_amount numeric, IN p_adjustment_note text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.delivery_add(IN p_actor bigint, IN p_id bigint, IN p_order_id bigint, IN p_received_at timestamp without time zone, IN p_notes text, IN p_lines jsonb, IN p_invoice text, IN p_invoice_date date, IN p_invoice_amount numeric, IN p_adjustment_note text) TO okn_inventory_billing;


--
-- Name: FUNCTION delivery_guard(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.delivery_guard() FROM PUBLIC;


--
-- Name: PROCEDURE document_number_next(IN p_prefix text, INOUT p_number bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.document_number_next(IN p_prefix text, INOUT p_number bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.document_number_next(IN p_prefix text, INOUT p_number bigint) TO okn_owner;
GRANT ALL ON PROCEDURE public.document_number_next(IN p_prefix text, INOUT p_number bigint) TO okn_cashier;
GRANT ALL ON PROCEDURE public.document_number_next(IN p_prefix text, INOUT p_number bigint) TO okn_inventory_billing;


--
-- Name: PROCEDURE generate_sales_history(IN p_total integer, IN p_from date, IN p_until timestamp without time zone, IN p_credit_until date, IN p_ledger_from date, IN p_seed double precision); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.generate_sales_history(IN p_total integer, IN p_from date, IN p_until timestamp without time zone, IN p_credit_until date, IN p_ledger_from date, IN p_seed double precision) FROM PUBLIC;


--
-- Name: FUNCTION okn_actor(p_user_id bigint, p_role text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_actor(p_user_id bigint, p_role text) FROM PUBLIC;


--
-- Name: FUNCTION okn_blank(p_value text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_blank(p_value text) FROM PUBLIC;


--
-- Name: FUNCTION okn_check_payment(p_amount numeric, p_method text, p_reference_no text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_check_payment(p_amount numeric, p_method text, p_reference_no text) FROM PUBLIC;


--
-- Name: FUNCTION okn_check_product(p_sku text, p_name text, p_category_id bigint, p_unit text, p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_check_product(p_sku text, p_name text, p_category_id bigint, p_unit text, p_cost numeric, p_markup integer, p_price numeric, p_conversions jsonb) FROM PUBLIC;


--
-- Name: FUNCTION okn_check_supplier(p_name text, p_payment_term text, p_phone text, p_agents jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_check_supplier(p_name text, p_payment_term text, p_phone text, p_agents jsonb) FROM PUBLIC;


--
-- Name: FUNCTION okn_fail(p_message text, p_field text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_fail(p_message text, p_field text) FROM PUBLIC;


--
-- Name: FUNCTION okn_money(p_amount numeric); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_money(p_amount numeric) FROM PUBLIC;


--
-- Name: FUNCTION okn_password_hash(p_hash text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_password_hash(p_hash text) FROM PUBLIC;


--
-- Name: FUNCTION okn_save_agents(p_supplier_id bigint, p_agents jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.okn_save_agents(p_supplier_id bigint, p_agents jsonb) FROM PUBLIC;


--
-- Name: FUNCTION payment_guard(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.payment_guard() FROM PUBLIC;


--
-- Name: FUNCTION pending_and_cancellations(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.pending_and_cancellations() FROM PUBLIC;
GRANT ALL ON FUNCTION public.pending_and_cancellations() TO okn_app;
GRANT ALL ON FUNCTION public.pending_and_cancellations() TO okn_readonly;


--
-- Name: PROCEDURE product_add(IN p_actor bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, INOUT p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.product_add(IN p_actor bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, INOUT p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.product_add(IN p_actor bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, INOUT p_id bigint) TO okn_owner;


--
-- Name: PROCEDURE product_change(IN p_actor bigint, IN p_id bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, IN p_price_change text, IN p_price_note text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.product_change(IN p_actor bigint, IN p_id bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, IN p_price_change text, IN p_price_note text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.product_change(IN p_actor bigint, IN p_id bigint, IN p_sku text, IN p_name text, IN p_category_id bigint, IN p_brand text, IN p_unit text, IN p_cost numeric, IN p_markup integer, IN p_price numeric, IN p_conversions jsonb, IN p_low_stock_level integer, IN p_price_change text, IN p_price_note text) TO okn_owner;


--
-- Name: PROCEDURE product_delivered_cost(IN p_actor bigint, IN p_delivery_id bigint, IN p_product_id bigint, IN p_cost numeric, IN p_price numeric, IN p_note text, INOUT p_old_cost numeric); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.product_delivered_cost(IN p_actor bigint, IN p_delivery_id bigint, IN p_product_id bigint, IN p_cost numeric, IN p_price numeric, IN p_note text, INOUT p_old_cost numeric) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.product_delivered_cost(IN p_actor bigint, IN p_delivery_id bigint, IN p_product_id bigint, IN p_cost numeric, IN p_price numeric, IN p_note text, INOUT p_old_cost numeric) TO okn_owner;
GRANT ALL ON PROCEDURE public.product_delivered_cost(IN p_actor bigint, IN p_delivery_id bigint, IN p_product_id bigint, IN p_cost numeric, IN p_price numeric, IN p_note text, INOUT p_old_cost numeric) TO okn_cashier;
GRANT ALL ON PROCEDURE public.product_delivered_cost(IN p_actor bigint, IN p_delivery_id bigint, IN p_product_id bigint, IN p_cost numeric, IN p_price numeric, IN p_note text, INOUT p_old_cost numeric) TO okn_inventory_billing;


--
-- Name: PROCEDURE purchase_order_add(IN p_actor bigint, IN p_id bigint, IN p_supplier_id bigint, IN p_expected date, IN p_notes text, IN p_lines jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.purchase_order_add(IN p_actor bigint, IN p_id bigint, IN p_supplier_id bigint, IN p_expected date, IN p_notes text, IN p_lines jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.purchase_order_add(IN p_actor bigint, IN p_id bigint, IN p_supplier_id bigint, IN p_expected date, IN p_notes text, IN p_lines jsonb) TO okn_owner;
GRANT ALL ON PROCEDURE public.purchase_order_add(IN p_actor bigint, IN p_id bigint, IN p_supplier_id bigint, IN p_expected date, IN p_notes text, IN p_lines jsonb) TO okn_cashier;
GRANT ALL ON PROCEDURE public.purchase_order_add(IN p_actor bigint, IN p_id bigint, IN p_supplier_id bigint, IN p_expected date, IN p_notes text, IN p_lines jsonb) TO okn_inventory_billing;


--
-- Name: PROCEDURE purchase_order_cancel(IN p_actor bigint, IN p_id bigint, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.purchase_order_cancel(IN p_actor bigint, IN p_id bigint, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.purchase_order_cancel(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_owner;
GRANT ALL ON PROCEDURE public.purchase_order_cancel(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.purchase_order_cancel(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_inventory_billing;


--
-- Name: PROCEDURE remove_sales_history(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.remove_sales_history() FROM PUBLIC;


--
-- Name: FUNCTION replication_status(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.replication_status() FROM PUBLIC;
GRANT ALL ON FUNCTION public.replication_status() TO okn_owner;
GRANT ALL ON FUNCTION public.replication_status() TO okn_readonly;


--
-- Name: PROCEDURE role_permission_save(IN p_actor bigint, IN p_role text, IN p_permission text, IN p_level text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.role_permission_save(IN p_actor bigint, IN p_role text, IN p_permission text, IN p_level text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.role_permission_save(IN p_actor bigint, IN p_role text, IN p_permission text, IN p_level text) TO okn_owner;


--
-- Name: PROCEDURE row_lock(IN p_table text, IN p_ids jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.row_lock(IN p_table text, IN p_ids jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.row_lock(IN p_table text, IN p_ids jsonb) TO okn_app;


--
-- Name: PROCEDURE sale_add(IN p_actor bigint, IN p_id bigint, IN p_payment_type text, IN p_customer_id bigint, IN p_lines jsonb, IN p_tendered numeric, IN p_discount numeric, IN p_discount_reason text, IN p_discount_approved_by bigint, IN p_use_credit_exception boolean); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.sale_add(IN p_actor bigint, IN p_id bigint, IN p_payment_type text, IN p_customer_id bigint, IN p_lines jsonb, IN p_tendered numeric, IN p_discount numeric, IN p_discount_reason text, IN p_discount_approved_by bigint, IN p_use_credit_exception boolean) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.sale_add(IN p_actor bigint, IN p_id bigint, IN p_payment_type text, IN p_customer_id bigint, IN p_lines jsonb, IN p_tendered numeric, IN p_discount numeric, IN p_discount_reason text, IN p_discount_approved_by bigint, IN p_use_credit_exception boolean) TO okn_owner;
GRANT ALL ON PROCEDURE public.sale_add(IN p_actor bigint, IN p_id bigint, IN p_payment_type text, IN p_customer_id bigint, IN p_lines jsonb, IN p_tendered numeric, IN p_discount numeric, IN p_discount_reason text, IN p_discount_approved_by bigint, IN p_use_credit_exception boolean) TO okn_cashier;
GRANT ALL ON PROCEDURE public.sale_add(IN p_actor bigint, IN p_id bigint, IN p_payment_type text, IN p_customer_id bigint, IN p_lines jsonb, IN p_tendered numeric, IN p_discount numeric, IN p_discount_reason text, IN p_discount_approved_by bigint, IN p_use_credit_exception boolean) TO okn_inventory_billing;


--
-- Name: PROCEDURE sale_cancel_decide(IN p_actor bigint, IN p_id bigint, IN p_approved boolean, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.sale_cancel_decide(IN p_actor bigint, IN p_id bigint, IN p_approved boolean, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.sale_cancel_decide(IN p_actor bigint, IN p_id bigint, IN p_approved boolean, IN p_reason text) TO okn_owner;


--
-- Name: PROCEDURE sale_cancel_request(IN p_actor bigint, IN p_id bigint, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.sale_cancel_request(IN p_actor bigint, IN p_id bigint, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.sale_cancel_request(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_owner;
GRANT ALL ON PROCEDURE public.sale_cancel_request(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.sale_cancel_request(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_inventory_billing;


--
-- Name: FUNCTION sale_guard(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.sale_guard() FROM PUBLIC;


--
-- Name: FUNCTION sale_items_totals(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.sale_items_totals() FROM PUBLIC;


--
-- Name: FUNCTION sale_number(p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.sale_number(p_id bigint) FROM PUBLIC;
GRANT ALL ON FUNCTION public.sale_number(p_id bigint) TO okn_app;
GRANT ALL ON FUNCTION public.sale_number(p_id bigint) TO okn_readonly;


--
-- Name: PROCEDURE sale_release(IN p_actor bigint, IN p_sale_id bigint, IN p_product_id bigint, IN p_quantity integer); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.sale_release(IN p_actor bigint, IN p_sale_id bigint, IN p_product_id bigint, IN p_quantity integer) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.sale_release(IN p_actor bigint, IN p_sale_id bigint, IN p_product_id bigint, IN p_quantity integer) TO okn_owner;
GRANT ALL ON PROCEDURE public.sale_release(IN p_actor bigint, IN p_sale_id bigint, IN p_product_id bigint, IN p_quantity integer) TO okn_cashier;
GRANT ALL ON PROCEDURE public.sale_release(IN p_actor bigint, IN p_sale_id bigint, IN p_product_id bigint, IN p_quantity integer) TO okn_inventory_billing;


--
-- Name: PROCEDURE sale_return_add(IN p_actor bigint, IN p_id bigint, IN p_sale_id bigint, IN p_reason text, IN p_owner_approved boolean, IN p_items jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.sale_return_add(IN p_actor bigint, IN p_id bigint, IN p_sale_id bigint, IN p_reason text, IN p_owner_approved boolean, IN p_items jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.sale_return_add(IN p_actor bigint, IN p_id bigint, IN p_sale_id bigint, IN p_reason text, IN p_owner_approved boolean, IN p_items jsonb) TO okn_owner;
GRANT ALL ON PROCEDURE public.sale_return_add(IN p_actor bigint, IN p_id bigint, IN p_sale_id bigint, IN p_reason text, IN p_owner_approved boolean, IN p_items jsonb) TO okn_cashier;
GRANT ALL ON PROCEDURE public.sale_return_add(IN p_actor bigint, IN p_id bigint, IN p_sale_id bigint, IN p_reason text, IN p_owner_approved boolean, IN p_items jsonb) TO okn_inventory_billing;


--
-- Name: FUNCTION sales_by_payment_type(p_from date, p_to date); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.sales_by_payment_type(p_from date, p_to date) FROM PUBLIC;
GRANT ALL ON FUNCTION public.sales_by_payment_type(p_from date, p_to date) TO okn_app;
GRANT ALL ON FUNCTION public.sales_by_payment_type(p_from date, p_to date) TO okn_readonly;


--
-- Name: FUNCTION sales_by_product(p_from date, p_to date); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.sales_by_product(p_from date, p_to date) FROM PUBLIC;
GRANT ALL ON FUNCTION public.sales_by_product(p_from date, p_to date) TO okn_app;
GRANT ALL ON FUNCTION public.sales_by_product(p_from date, p_to date) TO okn_readonly;


--
-- Name: FUNCTION sales_figures(p_from date, p_to date, p_by text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.sales_figures(p_from date, p_to date, p_by text) FROM PUBLIC;
GRANT ALL ON FUNCTION public.sales_figures(p_from date, p_to date, p_by text) TO okn_app;
GRANT ALL ON FUNCTION public.sales_figures(p_from date, p_to date, p_by text) TO okn_readonly;


--
-- Name: TABLE sales; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.sales TO okn_app;
GRANT SELECT ON TABLE public.sales TO okn_readonly;


--
-- Name: FUNCTION sales_matching(p_q text, p_type text, p_status text, p_from date, p_to date); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.sales_matching(p_q text, p_type text, p_status text, p_from date, p_to date) FROM PUBLIC;
GRANT ALL ON FUNCTION public.sales_matching(p_q text, p_type text, p_status text, p_from date, p_to date) TO okn_app;
GRANT ALL ON FUNCTION public.sales_matching(p_q text, p_type text, p_status text, p_from date, p_to date) TO okn_readonly;


--
-- Name: FUNCTION search_sales(p_q text, p_type text, p_status text, p_from date, p_to date, p_limit integer, p_offset integer); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.search_sales(p_q text, p_type text, p_status text, p_from date, p_to date, p_limit integer, p_offset integer) FROM PUBLIC;
GRANT ALL ON FUNCTION public.search_sales(p_q text, p_type text, p_status text, p_from date, p_to date, p_limit integer, p_offset integer) TO okn_app;
GRANT ALL ON FUNCTION public.search_sales(p_q text, p_type text, p_status text, p_from date, p_to date, p_limit integer, p_offset integer) TO okn_readonly;


--
-- Name: FUNCTION search_sales_totals(p_q text, p_type text, p_status text, p_from date, p_to date); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.search_sales_totals(p_q text, p_type text, p_status text, p_from date, p_to date) FROM PUBLIC;
GRANT ALL ON FUNCTION public.search_sales_totals(p_q text, p_type text, p_status text, p_from date, p_to date) TO okn_app;
GRANT ALL ON FUNCTION public.search_sales_totals(p_q text, p_type text, p_status text, p_from date, p_to date) TO okn_readonly;


--
-- Name: PROCEDURE setting_save(IN p_actor bigint, IN p_section text, IN p_values jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.setting_save(IN p_actor bigint, IN p_section text, IN p_values jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.setting_save(IN p_actor bigint, IN p_section text, IN p_values jsonb) TO okn_owner;


--
-- Name: PROCEDURE sign_in_attempt_add(IN p_username text, IN p_user_id bigint, IN p_result text, IN p_ip text, IN p_device text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.sign_in_attempt_add(IN p_username text, IN p_user_id bigint, IN p_result text, IN p_ip text, IN p_device text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.sign_in_attempt_add(IN p_username text, IN p_user_id bigint, IN p_result text, IN p_ip text, IN p_device text) TO okn_app;


--
-- Name: PROCEDURE statement_correction_add(IN p_actor bigint, IN p_customer_id bigint, IN p_month text, IN p_number text, IN p_correction text, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.statement_correction_add(IN p_actor bigint, IN p_customer_id bigint, IN p_month text, IN p_number text, IN p_correction text, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.statement_correction_add(IN p_actor bigint, IN p_customer_id bigint, IN p_month text, IN p_number text, IN p_correction text, IN p_reason text) TO okn_owner;


--
-- Name: PROCEDURE stock_count_add(IN p_actor bigint, IN p_id bigint, IN p_scope text, IN p_complete boolean, IN p_notes text, IN p_lines jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.stock_count_add(IN p_actor bigint, IN p_id bigint, IN p_scope text, IN p_complete boolean, IN p_notes text, IN p_lines jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.stock_count_add(IN p_actor bigint, IN p_id bigint, IN p_scope text, IN p_complete boolean, IN p_notes text, IN p_lines jsonb) TO okn_owner;
GRANT ALL ON PROCEDURE public.stock_count_add(IN p_actor bigint, IN p_id bigint, IN p_scope text, IN p_complete boolean, IN p_notes text, IN p_lines jsonb) TO okn_cashier;
GRANT ALL ON PROCEDURE public.stock_count_add(IN p_actor bigint, IN p_id bigint, IN p_scope text, IN p_complete boolean, IN p_notes text, IN p_lines jsonb) TO okn_inventory_billing;


--
-- Name: FUNCTION stock_movement_apply(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.stock_movement_apply() FROM PUBLIC;


--
-- Name: FUNCTION stock_movement_fill(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.stock_movement_fill() FROM PUBLIC;


--
-- Name: FUNCTION stock_movements_read_only(); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON FUNCTION public.stock_movements_read_only() FROM PUBLIC;


--
-- Name: PROCEDURE stock_post(IN p_actor bigint, IN p_product_id bigint, IN p_type text, IN p_source text, IN p_reference text, IN p_quantity integer, IN p_unit_cost numeric, IN p_notes text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.stock_post(IN p_actor bigint, IN p_product_id bigint, IN p_type text, IN p_source text, IN p_reference text, IN p_quantity integer, IN p_unit_cost numeric, IN p_notes text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.stock_post(IN p_actor bigint, IN p_product_id bigint, IN p_type text, IN p_source text, IN p_reference text, IN p_quantity integer, IN p_unit_cost numeric, IN p_notes text) TO okn_owner;
GRANT ALL ON PROCEDURE public.stock_post(IN p_actor bigint, IN p_product_id bigint, IN p_type text, IN p_source text, IN p_reference text, IN p_quantity integer, IN p_unit_cost numeric, IN p_notes text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.stock_post(IN p_actor bigint, IN p_product_id bigint, IN p_type text, IN p_source text, IN p_reference text, IN p_quantity integer, IN p_unit_cost numeric, IN p_notes text) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_add(IN p_actor bigint, IN p_code text, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb, INOUT p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_add(IN p_actor bigint, IN p_code text, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb, INOUT p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_add(IN p_actor bigint, IN p_code text, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb, INOUT p_id bigint) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_add(IN p_actor bigint, IN p_code text, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb, INOUT p_id bigint) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_add(IN p_actor bigint, IN p_code text, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb, INOUT p_id bigint) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_payment_term text, IN p_phone text, IN p_email text, IN p_address text, IN p_tin text, IN p_notes text, IN p_agents jsonb) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_payment_add(IN p_actor bigint, IN p_id bigint, IN p_invoice_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference text, IN p_note text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_payment_add(IN p_actor bigint, IN p_id bigint, IN p_invoice_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference text, IN p_note text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_payment_add(IN p_actor bigint, IN p_id bigint, IN p_invoice_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference text, IN p_note text) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_payment_add(IN p_actor bigint, IN p_id bigint, IN p_invoice_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference text, IN p_note text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_payment_add(IN p_actor bigint, IN p_id bigint, IN p_invoice_id bigint, IN p_paid_on date, IN p_amount numeric, IN p_method text, IN p_reference text, IN p_note text) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_payment_void(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_product_link(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_product_link(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_product_link(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_product_link(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_product_link(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_product_quote(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint, IN p_cost numeric); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_product_quote(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint, IN p_cost numeric) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_product_quote(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint, IN p_cost numeric) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_product_quote(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint, IN p_cost numeric) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_product_quote(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint, IN p_cost numeric) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_product_remove(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_product_remove(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_product_remove(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_product_remove(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_product_remove(IN p_actor bigint, IN p_supplier_id bigint, IN p_product_id bigint) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_return_add(IN p_actor bigint, IN p_id bigint, IN p_delivery_id bigint, IN p_resolution text, IN p_reason text, IN p_lines jsonb); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_return_add(IN p_actor bigint, IN p_id bigint, IN p_delivery_id bigint, IN p_resolution text, IN p_reason text, IN p_lines jsonb) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_return_add(IN p_actor bigint, IN p_id bigint, IN p_delivery_id bigint, IN p_resolution text, IN p_reason text, IN p_lines jsonb) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_return_add(IN p_actor bigint, IN p_id bigint, IN p_delivery_id bigint, IN p_resolution text, IN p_reason text, IN p_lines jsonb) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_return_add(IN p_actor bigint, IN p_id bigint, IN p_delivery_id bigint, IN p_resolution text, IN p_reason text, IN p_lines jsonb) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_return_replaced(IN p_actor bigint, IN p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_return_replaced(IN p_actor bigint, IN p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_return_replaced(IN p_actor bigint, IN p_id bigint) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_return_replaced(IN p_actor bigint, IN p_id bigint) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_return_replaced(IN p_actor bigint, IN p_id bigint) TO okn_inventory_billing;


--
-- Name: PROCEDURE supplier_status_set(IN p_actor bigint, IN p_id bigint, IN p_status text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.supplier_status_set(IN p_actor bigint, IN p_id bigint, IN p_status text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.supplier_status_set(IN p_actor bigint, IN p_id bigint, IN p_status text) TO okn_owner;
GRANT ALL ON PROCEDURE public.supplier_status_set(IN p_actor bigint, IN p_id bigint, IN p_status text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.supplier_status_set(IN p_actor bigint, IN p_id bigint, IN p_status text) TO okn_inventory_billing;


--
-- Name: PROCEDURE user_add(IN p_actor bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text, IN p_password_hash text, IN p_must_change boolean, INOUT p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_add(IN p_actor bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text, IN p_password_hash text, IN p_must_change boolean, INOUT p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_add(IN p_actor bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text, IN p_password_hash text, IN p_must_change boolean, INOUT p_id bigint) TO okn_owner;


--
-- Name: PROCEDURE user_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_change(IN p_actor bigint, IN p_id bigint, IN p_name text, IN p_username text, IN p_role text, IN p_phone text, IN p_email text, IN p_notes text) TO okn_owner;


--
-- Name: PROCEDURE user_deactivate(IN p_actor bigint, IN p_id bigint, IN p_reason text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_deactivate(IN p_actor bigint, IN p_id bigint, IN p_reason text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_deactivate(IN p_actor bigint, IN p_id bigint, IN p_reason text) TO okn_owner;


--
-- Name: PROCEDURE user_password_change_own(IN p_user_id bigint, IN p_password_hash text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_password_change_own(IN p_user_id bigint, IN p_password_hash text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_password_change_own(IN p_user_id bigint, IN p_password_hash text) TO okn_owner;
GRANT ALL ON PROCEDURE public.user_password_change_own(IN p_user_id bigint, IN p_password_hash text) TO okn_cashier;
GRANT ALL ON PROCEDURE public.user_password_change_own(IN p_user_id bigint, IN p_password_hash text) TO okn_inventory_billing;


--
-- Name: PROCEDURE user_password_set(IN p_actor bigint, IN p_id bigint, IN p_password_hash text, IN p_must_change boolean); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_password_set(IN p_actor bigint, IN p_id bigint, IN p_password_hash text, IN p_must_change boolean) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_password_set(IN p_actor bigint, IN p_id bigint, IN p_password_hash text, IN p_must_change boolean) TO okn_owner;


--
-- Name: PROCEDURE user_reactivate(IN p_actor bigint, IN p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_reactivate(IN p_actor bigint, IN p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_reactivate(IN p_actor bigint, IN p_id bigint) TO okn_owner;


--
-- Name: PROCEDURE user_sign_in_failed(IN p_user_id bigint, IN p_max integer, INOUT p_locked boolean, INOUT p_attempts integer); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_sign_in_failed(IN p_user_id bigint, IN p_max integer, INOUT p_locked boolean, INOUT p_attempts integer) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_sign_in_failed(IN p_user_id bigint, IN p_max integer, INOUT p_locked boolean, INOUT p_attempts integer) TO okn_app;


--
-- Name: PROCEDURE user_sign_in_succeeded(IN p_user_id bigint, IN p_device text, IN p_password_hash text); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_sign_in_succeeded(IN p_user_id bigint, IN p_device text, IN p_password_hash text) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_sign_in_succeeded(IN p_user_id bigint, IN p_device text, IN p_password_hash text) TO okn_app;


--
-- Name: PROCEDURE user_unlock(IN p_actor bigint, IN p_id bigint); Type: ACL; Schema: public; Owner: okaynauto
--

REVOKE ALL ON PROCEDURE public.user_unlock(IN p_actor bigint, IN p_id bigint) FROM PUBLIC;
GRANT ALL ON PROCEDURE public.user_unlock(IN p_actor bigint, IN p_id bigint) TO okn_owner;


--
-- Name: TABLE audit_logs; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.audit_logs TO okn_app;
GRANT SELECT ON TABLE public.audit_logs TO okn_readonly;


--
-- Name: SEQUENCE audit_logs_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.audit_logs_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.audit_logs_id_seq TO okn_readonly;


--
-- Name: TABLE backup_restores; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.backup_restores TO okn_app;
GRANT SELECT ON TABLE public.backup_restores TO okn_readonly;


--
-- Name: SEQUENCE backup_restores_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.backup_restores_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.backup_restores_id_seq TO okn_readonly;


--
-- Name: TABLE backup_schedule; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.backup_schedule TO okn_app;
GRANT SELECT ON TABLE public.backup_schedule TO okn_readonly;


--
-- Name: TABLE backups; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.backups TO okn_app;
GRANT SELECT ON TABLE public.backups TO okn_readonly;


--
-- Name: SEQUENCE backups_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.backups_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.backups_id_seq TO okn_readonly;


--
-- Name: TABLE cache; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.cache TO okn_app;
GRANT SELECT ON TABLE public.cache TO okn_readonly;


--
-- Name: TABLE cache_locks; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.cache_locks TO okn_app;
GRANT SELECT ON TABLE public.cache_locks TO okn_readonly;


--
-- Name: TABLE categories; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.categories TO okn_app;
GRANT SELECT ON TABLE public.categories TO okn_readonly;


--
-- Name: SEQUENCE categories_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.categories_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.categories_id_seq TO okn_readonly;


--
-- Name: TABLE customer_payment_corrections; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.customer_payment_corrections TO okn_app;
GRANT SELECT ON TABLE public.customer_payment_corrections TO okn_readonly;


--
-- Name: SEQUENCE customer_payment_corrections_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.customer_payment_corrections_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.customer_payment_corrections_id_seq TO okn_readonly;


--
-- Name: TABLE customer_payments; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.customer_payments TO okn_app;
GRANT SELECT ON TABLE public.customer_payments TO okn_readonly;


--
-- Name: SEQUENCE customer_payments_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.customer_payments_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.customer_payments_id_seq TO okn_readonly;


--
-- Name: TABLE customer_refunds; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.customer_refunds TO okn_app;
GRANT SELECT ON TABLE public.customer_refunds TO okn_readonly;


--
-- Name: SEQUENCE customer_refunds_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.customer_refunds_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.customer_refunds_id_seq TO okn_readonly;


--
-- Name: TABLE customers; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.customers TO okn_app;
GRANT SELECT ON TABLE public.customers TO okn_readonly;


--
-- Name: SEQUENCE customers_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.customers_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.customers_id_seq TO okn_readonly;


--
-- Name: TABLE deliveries; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.deliveries TO okn_app;
GRANT SELECT ON TABLE public.deliveries TO okn_readonly;


--
-- Name: SEQUENCE deliveries_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.deliveries_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.deliveries_id_seq TO okn_readonly;


--
-- Name: TABLE delivery_lines; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.delivery_lines TO okn_app;
GRANT SELECT ON TABLE public.delivery_lines TO okn_readonly;


--
-- Name: SEQUENCE delivery_lines_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.delivery_lines_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.delivery_lines_id_seq TO okn_readonly;


--
-- Name: TABLE document_sequences; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.document_sequences TO okn_app;
GRANT SELECT ON TABLE public.document_sequences TO okn_readonly;


--
-- Name: TABLE failed_jobs; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.failed_jobs TO okn_app;
GRANT SELECT ON TABLE public.failed_jobs TO okn_readonly;


--
-- Name: SEQUENCE failed_jobs_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.failed_jobs_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.failed_jobs_id_seq TO okn_readonly;


--
-- Name: TABLE job_batches; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.job_batches TO okn_app;
GRANT SELECT ON TABLE public.job_batches TO okn_readonly;


--
-- Name: TABLE jobs; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.jobs TO okn_app;
GRANT SELECT ON TABLE public.jobs TO okn_readonly;


--
-- Name: SEQUENCE jobs_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.jobs_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.jobs_id_seq TO okn_readonly;


--
-- Name: TABLE migrations; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.migrations TO okn_app;
GRANT SELECT ON TABLE public.migrations TO okn_readonly;


--
-- Name: SEQUENCE migrations_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.migrations_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.migrations_id_seq TO okn_readonly;


--
-- Name: TABLE product_conversions; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.product_conversions TO okn_app;
GRANT SELECT ON TABLE public.product_conversions TO okn_readonly;


--
-- Name: SEQUENCE product_conversions_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.product_conversions_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.product_conversions_id_seq TO okn_readonly;


--
-- Name: TABLE product_prices; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.product_prices TO okn_app;
GRANT SELECT ON TABLE public.product_prices TO okn_readonly;


--
-- Name: SEQUENCE product_prices_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.product_prices_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.product_prices_id_seq TO okn_readonly;


--
-- Name: TABLE products; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.products TO okn_app;
GRANT SELECT ON TABLE public.products TO okn_readonly;


--
-- Name: SEQUENCE products_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.products_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.products_id_seq TO okn_readonly;


--
-- Name: TABLE purchase_order_lines; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.purchase_order_lines TO okn_app;
GRANT SELECT ON TABLE public.purchase_order_lines TO okn_readonly;


--
-- Name: SEQUENCE purchase_order_lines_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.purchase_order_lines_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.purchase_order_lines_id_seq TO okn_readonly;


--
-- Name: TABLE purchase_orders; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.purchase_orders TO okn_app;
GRANT SELECT ON TABLE public.purchase_orders TO okn_readonly;


--
-- Name: SEQUENCE purchase_orders_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.purchase_orders_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.purchase_orders_id_seq TO okn_readonly;


--
-- Name: TABLE role_permissions; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.role_permissions TO okn_app;
GRANT SELECT ON TABLE public.role_permissions TO okn_readonly;


--
-- Name: TABLE sale_items; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.sale_items TO okn_app;
GRANT SELECT ON TABLE public.sale_items TO okn_readonly;


--
-- Name: SEQUENCE sale_items_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.sale_items_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.sale_items_id_seq TO okn_readonly;


--
-- Name: TABLE sale_releases; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.sale_releases TO okn_app;
GRANT SELECT ON TABLE public.sale_releases TO okn_readonly;


--
-- Name: SEQUENCE sale_releases_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.sale_releases_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.sale_releases_id_seq TO okn_readonly;


--
-- Name: TABLE sale_return_items; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.sale_return_items TO okn_app;
GRANT SELECT ON TABLE public.sale_return_items TO okn_readonly;


--
-- Name: SEQUENCE sale_return_items_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.sale_return_items_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.sale_return_items_id_seq TO okn_readonly;


--
-- Name: TABLE sale_returns; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.sale_returns TO okn_app;
GRANT SELECT ON TABLE public.sale_returns TO okn_readonly;


--
-- Name: SEQUENCE sale_returns_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.sale_returns_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.sale_returns_id_seq TO okn_readonly;


--
-- Name: SEQUENCE sales_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.sales_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.sales_id_seq TO okn_readonly;


--
-- Name: TABLE sessions; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.sessions TO okn_app;
GRANT SELECT ON TABLE public.sessions TO okn_readonly;


--
-- Name: TABLE settings; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.settings TO okn_app;
GRANT SELECT ON TABLE public.settings TO okn_readonly;


--
-- Name: TABLE sign_in_attempts; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.sign_in_attempts TO okn_app;
GRANT SELECT ON TABLE public.sign_in_attempts TO okn_readonly;


--
-- Name: SEQUENCE sign_in_attempts_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.sign_in_attempts_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.sign_in_attempts_id_seq TO okn_readonly;


--
-- Name: TABLE statement_corrections; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.statement_corrections TO okn_app;
GRANT SELECT ON TABLE public.statement_corrections TO okn_readonly;


--
-- Name: SEQUENCE statement_corrections_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.statement_corrections_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.statement_corrections_id_seq TO okn_readonly;


--
-- Name: TABLE stock_alerts; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.stock_alerts TO okn_app;
GRANT SELECT ON TABLE public.stock_alerts TO okn_readonly;


--
-- Name: SEQUENCE stock_alerts_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.stock_alerts_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.stock_alerts_id_seq TO okn_readonly;


--
-- Name: TABLE stock_count_lines; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.stock_count_lines TO okn_app;
GRANT SELECT ON TABLE public.stock_count_lines TO okn_readonly;


--
-- Name: SEQUENCE stock_count_lines_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.stock_count_lines_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.stock_count_lines_id_seq TO okn_readonly;


--
-- Name: TABLE stock_counts; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.stock_counts TO okn_app;
GRANT SELECT ON TABLE public.stock_counts TO okn_readonly;


--
-- Name: SEQUENCE stock_counts_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.stock_counts_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.stock_counts_id_seq TO okn_readonly;


--
-- Name: TABLE stock_movements; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.stock_movements TO okn_app;
GRANT SELECT ON TABLE public.stock_movements TO okn_readonly;


--
-- Name: SEQUENCE stock_movements_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.stock_movements_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.stock_movements_id_seq TO okn_readonly;


--
-- Name: TABLE supplier_agents; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.supplier_agents TO okn_app;
GRANT SELECT ON TABLE public.supplier_agents TO okn_readonly;


--
-- Name: SEQUENCE supplier_agents_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.supplier_agents_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.supplier_agents_id_seq TO okn_readonly;


--
-- Name: TABLE supplier_invoices; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.supplier_invoices TO okn_app;
GRANT SELECT ON TABLE public.supplier_invoices TO okn_readonly;


--
-- Name: SEQUENCE supplier_invoices_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.supplier_invoices_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.supplier_invoices_id_seq TO okn_readonly;


--
-- Name: TABLE supplier_payments; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.supplier_payments TO okn_app;
GRANT SELECT ON TABLE public.supplier_payments TO okn_readonly;


--
-- Name: SEQUENCE supplier_payments_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.supplier_payments_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.supplier_payments_id_seq TO okn_readonly;


--
-- Name: TABLE supplier_products; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.supplier_products TO okn_app;
GRANT SELECT ON TABLE public.supplier_products TO okn_readonly;


--
-- Name: TABLE supplier_return_lines; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.supplier_return_lines TO okn_app;
GRANT SELECT ON TABLE public.supplier_return_lines TO okn_readonly;


--
-- Name: SEQUENCE supplier_return_lines_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.supplier_return_lines_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.supplier_return_lines_id_seq TO okn_readonly;


--
-- Name: TABLE supplier_returns; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.supplier_returns TO okn_app;
GRANT SELECT ON TABLE public.supplier_returns TO okn_readonly;


--
-- Name: SEQUENCE supplier_returns_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.supplier_returns_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.supplier_returns_id_seq TO okn_readonly;


--
-- Name: TABLE suppliers; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.suppliers TO okn_app;
GRANT SELECT ON TABLE public.suppliers TO okn_readonly;


--
-- Name: SEQUENCE suppliers_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.suppliers_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.suppliers_id_seq TO okn_readonly;


--
-- Name: TABLE users; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON TABLE public.users TO okn_app;
GRANT SELECT ON TABLE public.users TO okn_readonly;


--
-- Name: SEQUENCE users_id_seq; Type: ACL; Schema: public; Owner: okaynauto
--

GRANT SELECT ON SEQUENCE public.users_id_seq TO okn_app;
GRANT SELECT ON SEQUENCE public.users_id_seq TO okn_readonly;


--
-- Name: DEFAULT PRIVILEGES FOR SEQUENCES; Type: DEFAULT ACL; Schema: public; Owner: okaynauto
--

ALTER DEFAULT PRIVILEGES FOR ROLE okaynauto IN SCHEMA public GRANT SELECT ON SEQUENCES TO okn_app;
ALTER DEFAULT PRIVILEGES FOR ROLE okaynauto IN SCHEMA public GRANT SELECT ON SEQUENCES TO okn_readonly;


--
-- Name: DEFAULT PRIVILEGES FOR TABLES; Type: DEFAULT ACL; Schema: public; Owner: okaynauto
--

ALTER DEFAULT PRIVILEGES FOR ROLE okaynauto IN SCHEMA public GRANT SELECT ON TABLES TO okn_app;
ALTER DEFAULT PRIVILEGES FOR ROLE okaynauto IN SCHEMA public GRANT SELECT ON TABLES TO okn_readonly;


--
-- PostgreSQL database dump complete
--

\unrestrict QkibNlGW1Fclo3eRljC9bzaT7BxLSHf2YVCn8bVHbawFzf28IbxhadOa5nBBqDW

