<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Migration to retire bank transfer payment methods. Tables referenced: provider_payment_methods. */
return new class extends Migration
{
    /**
     * Applies this migration using Laravel’s schema or database API.
     */
    public function up(): void
    {
        DB::transaction(function () {
            $methods = DB::table('provider_payment_methods');
            $legacy = (clone $methods)->where('type', 'bank');
            $profiles = (clone $legacy)->whereNull('deleted_at')->where('is_default', true)
                ->distinct()->pluck('provider_profile_id');

            $legacy->update(['is_active' => false, 'is_default' => false]);

            foreach ($profiles as $profileId) {
                $active = (clone $methods)->where('provider_profile_id', $profileId)
                    ->whereIn('type', ['qrph', 'gcash', 'maya'])->whereNull('deleted_at')->where('is_active', true);
                if (! (clone $active)->where('is_default', true)->exists()) {
                    $replacement = $active->orderBy('id')->value('id');
                    if ($replacement !== null) {
                        (clone $methods)->where('id', $replacement)->update(['is_default' => true]);
                    }
                }
            }
        });
    }

    /**
     * Leaves the existing data in place when Laravel rolls back this migration.
     */
    public function down(): void
    {
        // The previous default and active flags cannot be inferred safely.
    }
};
