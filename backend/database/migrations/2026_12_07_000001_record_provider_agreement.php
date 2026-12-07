<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_profiles', function (Blueprint $table) {
            $table->timestamp('agreement_accepted_at')->nullable();
            $table->string('agreement_version', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('provider_profiles', fn (Blueprint $table) => $table->dropColumn(['agreement_accepted_at', 'agreement_version']));
    }
};
