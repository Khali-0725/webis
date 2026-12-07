<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to record provider agreement. Tables referenced: provider_profiles. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->timestamp('agreement_accepted_at')->nullable();
            $table->string('agreement_version', 16)->nullable();
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn(['agreement_accepted_at', 'agreement_version']));
    }
};
