<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_payment_methods', function (Blueprint $table) {
            // Deployments may have either the original or the QR-only SQL enum.
            $table->string('type', 20)->change();
            $table->text('account_number')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('provider_payment_methods', fn (Blueprint $table) => $table->dropColumn('account_number'));
    }
};
