<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migration to create password reset challenges table. Tables referenced: password_reset_challenges. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        Schema::create('password_reset_challenges', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash');
            $table->timestamp('code_expires_at');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->string('grant_hash')->nullable();
            $table->timestamp('grant_expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Runs the rollback steps for this migration through Laravel’s schema or database API.
     */
    public function down(): void
    {
        Schema::dropIfExists('password_reset_challenges');
    }
};
