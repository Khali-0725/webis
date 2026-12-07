<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to add provider welcome message. Tables referenced: provider_profiles, messages. */
return new class extends Migration {
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->string('welcome_message', 500)->nullable();
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('is_automated')->default(false);
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('is_automated'));
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn('welcome_message'));
    }
};
