<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `updated_at` cannot signal an edit - marking a message read bumps it too -
 * so an explicit stamp marks messages whose body the sender changed.
 */
/** Migration to add edited at to messages table. Tables referenced: messages. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('read_at');
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
};
