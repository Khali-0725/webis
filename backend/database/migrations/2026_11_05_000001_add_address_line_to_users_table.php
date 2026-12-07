<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to add address line to users table. Tables referenced: users. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('address_line', 255)->nullable()->after('phone');
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('address_line');
        });
    }
};
