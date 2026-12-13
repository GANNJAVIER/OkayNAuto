<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 0: Foundation. What each role may do, the audit trail, the store
 * settings and the counters behind document numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The level of each permission for the Cashier and Inventory/Billing roles.
        // The Owner role always has every permission and has no rows here; the list
        // of permissions (name, area, owner-only, default) is in RoleService.
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role', 20);
            $table->string('permission', 40);
            $table->string('level', 10);                      // App\Enums\PermissionLevel
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamp('updated_at')->nullable();

            $table->primary(['role', 'permission']);
        });

        // Who did what and when. Rows are only ever added (see the trigger below).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('at')->useCurrent();
            $table->foreignId('user_id')->nullable()->constrained('users'); // null: done by the system
            $table->string('module', 40);
            $table->string('event', 20);                      // App\Enums\AuditEvent
            $table->string('action', 120);
            $table->string('reference', 80)->nullable();      // SR-0154, PO-0062, a username…
            $table->text('description')->nullable();
            $table->jsonb('changes')->nullable();             // [{field, old, new}]
            $table->string('reason', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('device', 80)->nullable();

            $table->index('at');
            $table->index(['user_id', 'at']);
            $table->index('reference');
        });

        // The audit trail cannot be edited or deleted, even by mistake in code.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_logs_read_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'The audit trail cannot be changed or deleted.';
            END;
            $$;
            CREATE TRIGGER audit_logs_read_only BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION audit_logs_read_only();
        SQL);

        // One row per Settings section; its values are a JSON object.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('section', 20)->primary();
            $table->jsonb('values');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamp('updated_at')->nullable();
        });

        // The last number issued for each document prefix (SR, PO, DR…). A number is
        // taken with one UPDATE … RETURNING, so two counters never get the same one.
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->string('prefix', 10)->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('settings');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_read_only ON audit_logs; DROP FUNCTION IF EXISTS audit_logs_read_only();');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('role_permissions');
    }
};
