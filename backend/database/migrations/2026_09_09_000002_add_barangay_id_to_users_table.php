<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links every account to the barangay they live in.
 *
 * Added as its own migration rather than editing the Phase 1 users
 * migration: barangays must exist before the foreign key can, and shipped
 * migrations are never rewritten.
 */
/** Migration to add barangay id to users table. Tables referenced: users. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('barangay_id')
                ->nullable()
                ->after('avatar_path')
                ->constrained()
                ->nullOnDelete();

            // Client-side barangay filtering in search and admin user lists.
            $table->index('barangay_id');
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('barangay_id');
            $table->dropIndex(['barangay_id']);
        });
    }
};
