<?php

namespace App\Services;

use App\Models\ProviderProfile;
use App\Models\ProviderViolation;
use App\Models\Report;
use App\Models\User;

/**
 * Implements provider report resolution service logic used by the Laravel application.
 */
class ProviderReportResolutionService
{
    public const PENALTY_POINTS = 5;

    /**
     * Issue for resolved report. It locks rows while the transaction is active, saves changes
     * through the database or model layer, records an audit entry. Receives $report, $admin.
     */
    public function issueForResolvedReport(Report $report, User $admin): ?ProviderViolation
    {
        if (! $report->reporter?->isClient() || ! $report->target_user_id) {
            return null;
        }

        $profile = ProviderProfile::query()
            ->where('user_id', $report->target_user_id)
            ->lockForUpdate()
            ->first();
        if (! $profile) {
            return null;
        }

        $violation = ProviderViolation::firstOrCreate(
            ['report_id' => $report->id],
            [
                'provider_profile_id' => $profile->id,
                'issued_by' => $admin->id,
                'penalty_points' => self::PENALTY_POINTS,
                'reason' => $report->reason->label(),
            ],
        );

        if ($violation->wasRecentlyCreated) {
            \App\Support\AuditLogger::record($admin, 'provider.violation_recorded', $profile, [
                'basis' => 'User report', 'reason' => $report->reason->label(),
            ]);
            $profile->forceFill([
                'performance_rate' => max(0, (int) $profile->performance_rate - self::PENALTY_POINTS),
                'violation_count' => (int) $profile->violation_count + 1,
            ])->save();
        }

        return $violation;
    }
}
