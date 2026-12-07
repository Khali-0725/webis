<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to add holiday exclusion. Tables referenced: provider_profiles. */
return new class extends Migration {
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->boolean('exclude_all_holidays')->default(false));
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn('exclude_all_holidays'));
    }
};
