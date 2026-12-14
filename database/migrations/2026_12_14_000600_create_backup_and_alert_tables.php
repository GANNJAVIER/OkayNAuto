<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backend phase 5: Backup & Restore history and schedule, and low-stock alerts.
 *
 * A backup row is the record of one pg_dump file (failed attempts are kept too);
 * a restore row records which backup (or uploaded file) was restored, the safety
 * copy made first, who did it and why. The schedule is one row. Stock alerts are
 * raised when a product drops to its low-stock level and resolved when it is
 * restocked above it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->id();
            $table->string('file_name', 120)->unique();       // backup-20261206-1900.dump
            $table->string('type', 20);                       // App\Enums\BackupType
            $table->string('status', 10);                     // App\Enums\BackupStatus
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('usb_copied_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users'); // null: the daily schedule

            $table->index('started_at');
        });
        DB::statement("ALTER TABLE backups ADD CONSTRAINT backups_type_check CHECK (type IN ('automatic', 'manual', 'before_restore'))");
        DB::statement("ALTER TABLE backups ADD CONSTRAINT backups_status_check CHECK (
            (status = 'completed' AND size_bytes IS NOT NULL AND finished_at IS NOT NULL AND error IS NULL)
            OR (status = 'failed' AND error IS NOT NULL))");
        DB::statement('ALTER TABLE backups ADD CONSTRAINT backups_finished_check CHECK (finished_at IS NULL OR finished_at >= started_at)');

        Schema::create('backup_restores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_id')->nullable()->constrained('backups')->nullOnDelete(); // null: an uploaded file
            $table->string('file_name', 120);                 // kept even if the backup is deleted later
            $table->timestamp('backup_taken_at')->nullable(); // when the restored copy was made
            $table->foreignId('safety_backup_id')->nullable()->constrained('backups')->nullOnDelete();
            $table->string('reason', 500);
            $table->string('status', 10);                     // App\Enums\BackupStatus
            $table->string('error', 500)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('restored_by')->constrained('users');

            $table->index('started_at');
        });
        DB::statement("ALTER TABLE backup_restores ADD CONSTRAINT backup_restores_status_check CHECK (
            status = 'completed' OR (status = 'failed' AND error IS NOT NULL))");

        // One row: the daily automatic backup.
        Schema::create('backup_schedule', function (Blueprint $table) {
            $table->smallInteger('id')->primary()->default(1);
            $table->boolean('enabled')->default(true);
            $table->time('run_at')->default('19:00');
            $table->unsignedSmallInteger('keep')->default(14); // how many automatic backups to keep
            $table->string('location', 255);
            $table->boolean('copy_to_usb')->default(false);
            $table->string('usb_location', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamp('updated_at')->nullable();
        });
        DB::statement('ALTER TABLE backup_schedule ADD CONSTRAINT backup_schedule_one_row CHECK (id = 1)');
        DB::statement('ALTER TABLE backup_schedule ADD CONSTRAINT backup_schedule_keep_check CHECK (keep BETWEEN 1 AND 365)');
        DB::statement('ALTER TABLE backup_schedule ADD CONSTRAINT backup_schedule_usb_check CHECK (NOT copy_to_usb OR usb_location IS NOT NULL)');

        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements'); // the movement that raised it
            $table->integer('stock');                         // on hand when raised
            $table->integer('low_stock_level');               // the level it reached
            $table->timestamp('raised_at')->useCurrent();
            $table->timestamp('resolved_at')->nullable();      // restocked above the level

            $table->index(['product_id', 'resolved_at']);
        });
        // At most one open alert per product.
        DB::statement('CREATE UNIQUE INDEX stock_alerts_one_open ON stock_alerts (product_id) WHERE resolved_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
        Schema::dropIfExists('backup_schedule');
        Schema::dropIfExists('backup_restores');
        Schema::dropIfExists('backups');
    }
};
