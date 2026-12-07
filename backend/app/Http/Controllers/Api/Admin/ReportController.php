<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ReportStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolveReportRequest;
use App\Http\Resources\Admin\ReportResource;
use App\Models\Report;
use App\Notifications\AccountEventNotification;
use App\Support\AdminRecordFilters;
use App\Support\Api\ApiResponse;
use App\Support\ArchiveAccess;
use App\Support\AuditLogger;
use App\Support\TrashFilter;
use App\Services\ProviderReportResolutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Handles report API requests and returns responses to the React application.
 */
class ReportController extends Controller
{
    /**
     * Lists report records for the caller. It uses validated input, reads matching records,
     * returns the standard API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate([
            'status' => ['sometimes', Rule::in(ReportStatus::values())],
        ])['status'] ?? null;

        $reports = TrashFilter::apply(Report::query(), $request)
            ->with('reporter', 'handledByUser', 'providerViolation')
            ->when($status, fn ($query) => $query->where('status', $status));

        $reports = AdminRecordFilters::apply($reports, $request)
            ->paginate(min($request->integer('per_page', 15), config('webis.pagination.max')));

        return ApiResponse::paginated($reports, ReportResource::class);
    }

    /**
     * Handles resolve for report. It uses validated input, groups changes in a database
     * transaction, locks rows while the transaction is active, reads matching records, saves
     * changes through the database or model layer. Receives $request, $report, $resolutionService.
     */
    public function resolve(ResolveReportRequest $request, Report $report, ProviderReportResolutionService $resolutionService): JsonResponse
    {
        $report = DB::transaction(function () use ($request, $report, $resolutionService) {
            $locked = Report::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($locked->status->isClosed() || ($locked->status === ReportStatus::Reviewing && $request->validated('status') === ReportStatus::Reviewing->value)) {
                throw DomainException::conflict('This report has already been reviewed or closed. Refresh the list.');
            }
            $locked->forceFill([
                'status' => $request->validated('status'),
                'handled_by' => $request->user()->id,
                'handled_at' => now(),
                'handling_notes' => $request->validated('reason_category') === 'other' ? $request->validated('handling_notes') : (\App\Support\DecisionReason::ACCOUNT[$request->validated('reason_category')] ?? $request->validated('handling_notes')),
            ])->save();

            if ($locked->status === ReportStatus::Resolved) {
                $resolutionService->issueForResolvedReport($locked->load('reporter'), $request->user());
            }

            AuditLogger::record($request->user(), $locked->status === ReportStatus::Reviewing ? 'report.acknowledged' : 'report.resolved', $locked, [
                'status' => $locked->status->value,
                'reason_category' => $request->validated('reason_category'),
                'reason' => $locked->handling_notes,
            ], $request);

            return $locked;
        });
        $audience = $report->reporter?->isProvider() ? 'provider' : 'client';
        $report->reporter?->notify(new AccountEventNotification(
            $report->status === ReportStatus::Reviewing ? 'report.acknowledged' : 'report.status_updated',
            "Your report status is now {$report->status->label()}.",
            "/{$audience}/reports",
        ));

        return ApiResponse::ok(new ReportResource($report->fresh(['reporter', 'handledByUser', 'providerViolation'])), 'Report updated.');
    }

    /**
     * Returns the requested report record. It returns the standard API response. Receives $report.
     */
    public function show(Report $report): JsonResponse
    {
        ArchiveAccess::record($report);

        return ApiResponse::ok(new ReportResource($report->load(['reporter', 'handledByUser', 'providerViolation'])));
    }

    /**
     * Removes the selected report record according to the model’s deletion rules. It changes the
     * record’s stored or archived state, records an audit entry, returns the standard API
     * response. Receives $request, $report.
     */
    public function destroy(Request $request, Report $report): JsonResponse
    {
        $report->delete();

        AuditLogger::record($request->user(), 'report.deleted', $report, [], $request);

        return ApiResponse::noContent('Report moved to trash.');
    }

    /**
     * Restores an archived report record. It changes the record’s stored or archived state,
     * records an audit entry, returns the standard API response. Receives $request, $report.
     */
    public function restore(Request $request, Report $report): JsonResponse
    {
        if (! $report->trashed()) {
            throw DomainException::conflict('This report is not deleted.');
        }

        $report->restore();

        AuditLogger::record($request->user(), 'report.restored', $report, [], $request);

        return ApiResponse::ok(new ReportResource($report->fresh(['reporter', 'handledByUser'])), 'Report restored.');
    }
}
