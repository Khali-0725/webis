<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to encrypt provider payment account number. Tables referenced: provider_payment_methods. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('provider_payment_methods', function (Blueprint $table) {
            // Deployments may have either the original or the QR-only SQL enum.
            $table->string('type', 20)->change();
            $table->text('account_number')->nullable();
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('provider_payment_methods', fn (Blueprint $table) => $table->dropColumn('account_number'));
    }
};
