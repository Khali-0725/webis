<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to add google id to users table. Tables referenced: users. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nullable + unique: most rows stay null (password accounts).
            // Set once, on first successful "Continue with Google" - either
            // at account creation or when it links onto a matching, already
            // password-registered email.
            $table->string('google_id')->nullable()->unique()->after('email');
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('google_id');
        });
    }
};
