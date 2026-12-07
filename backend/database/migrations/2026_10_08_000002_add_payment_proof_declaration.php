<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to add payment proof declaration. Tables referenced: payment_proofs. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('payment_proofs', function (Blueprint $table) {
            // Nullable preserves the audit history of proofs uploaded before
            // this revision. New submissions must supply both values.
            $table->decimal('declared_amount', 10, 2)->nullable();
            $table->timestamp('paid_at')->nullable();
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('payment_proofs', fn (Blueprint $table) => $table->dropColumn(['declared_amount', 'paid_at']));
    }
};
