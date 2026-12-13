<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff accounts and their sign-in history (Phase 0: Foundation).
 *
 * Users are never deleted: a user who leaves is deactivated, so their sales,
 * payments and audit trail entries keep pointing at them. People sign in
 * with a username (no email needed); passwords are hashed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('username', 30)->unique();
            $table->string('role', 20);                       // App\Enums\Role
            $table->string('status', 10)->default('active');  // App\Enums\UserStatus
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_changed_at')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by')->nullable()->constrained('users');
            $table->string('deactivation_reason', 255)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_device', 80)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users'); // null: created at install
            $table->rememberToken();
            $table->timestamps();

            $table->index(['role', 'status']);
        });

        // One row per sign-in attempt, kept for the user page's sign-in history.
        Schema::create('sign_in_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users'); // null: unknown username
            $table->string('username', 50);
            $table->string('result', 20);                     // App\Enums\SignInResult
            $table->string('ip', 45)->nullable();
            $table->string('device', 80)->nullable();
            $table->timestamp('at')->useCurrent();

            $table->index(['user_id', 'at']);
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('sign_in_attempts');
        Schema::dropIfExists('users');
    }
};
