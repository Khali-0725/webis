<?php

use Database\Seeders\CaviteBarangaySeeder;
use Illuminate\Database\Migrations\Migration;

/** Migration to refresh tanza barangay coordinates. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        (new CaviteBarangaySeeder())->run();
    }

    /**
     * Leaves the existing data in place when Laravel rolls back this migration.
     */
    public function down(): void
    {
        // Coordinates are reference data; keep them on rollback.
    }
};
