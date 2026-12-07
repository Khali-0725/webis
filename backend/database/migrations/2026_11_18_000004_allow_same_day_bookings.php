<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Migration to allow same day bookings. Tables referenced: system_settings. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        DB::table('system_settings')
            ->where('key', 'booking.min_lead_hours')
            ->update(['value' => json_encode(0), 'updated_at' => now()]);
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        DB::table('system_settings')
            ->where('key', 'booking.min_lead_hours')
            ->update(['value' => json_encode(24), 'updated_at' => now()]);
    }
};
