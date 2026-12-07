<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to add replacement requested to verification documents table. Tables referenced: provider_verification_documents. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('provider_verification_documents', function (Blueprint $table) {
            $table->boolean('replacement_requested')->default(false)->after('status');
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('provider_verification_documents', function (Blueprint $table) {
            $table->dropColumn('replacement_requested');
        });
    }
};
