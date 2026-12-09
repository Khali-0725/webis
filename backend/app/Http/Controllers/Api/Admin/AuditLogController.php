<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AuditLogResource;
use App\Models\AuditLog;
use App\Support\Api\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handles audit log API requests and returns responses to the React application.
 */
class AuditLogController extends Controller
{
    /**
     * Returns a paginated audit trail for the authorized dashboard.
     * The provider scope uses the signed-in account and its related records before pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $logs = $this->filteredLogs($request)->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(max(1, min(100, $request->integer('per_page', 20))));

        return ApiResponse::paginated($logs, AuditLogResource::class);
    }

    /**
     * Streams the filtered audit records as CSV, using the same ownership rules as the list.
     * Uses the provider resource’s field allowlist for provider downloads.
     */
    public function export(Request $request): StreamedResponse
    {
        $logs = $this->filteredLogs($request, true);
        $viewerId = $request->user()->id;

        return response()->streamDownload(function () use ($logs, $viewerId) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Date & time (Asia/Manila)', 'Action', 'Details', 'Status'], escape: '');

            foreach ($logs->lazyByIdDesc(500) as $log) {
                $entry = AuditLogResource::providerEntry($log, $viewerId);
                $values = [
                    $log->created_at?->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'),
                    $entry['action_label'],
                    $entry['details'],
                    $entry['status'],
                ];

                fputcsv($output, array_map(
                    static fn ($text) => preg_match('/^[\s\x00-\x1F]*[=+@-]|^[\t\r\n]/u', (string) $text) ? "'".$text : $text,
                    $values,
                ), escape: '');
            }

            fclose($output);
        }, 'serbisyolink-audit-logs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Applies the requested filters and builds the query used for both listing and export.
     * Converts Philippine calendar dates to UTC bounds for fields stored as timestamps.
     */
    private function filteredLogs(Request $request, bool $export = false): Builder
    {
        abort_unless($request->user()->isProvider(), 403);

        $dateRules = [$export ? 'required' : 'sometimes', 'date_format:Y-m-d'];
        $filters = $request->validate([
            'action' => ['sometimes', 'string', 'max:150'],
            'auditable_type' => ['sometimes', 'string', 'max:150'],
            'from' => $dateRules,
            'to' => $request->filled('from') ? [...$dateRules, 'after_or_equal:from'] : $dateRules,
        ]);

        $query = AuditLog::query()->with('actor')
            ->when($filters['auditable_type'] ?? null, fn ($query, $type) => $query->where('auditable_type', 'like', "%{$type}%"))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=',
                CarbonImmutable::parse($from, 'Asia/Manila')->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<',
                CarbonImmutable::parse($to, 'Asia/Manila')->addDay()->startOfDay()->utc()));

        foreach (preg_split('/\s+/', trim($filters['action'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $word = strtolower($word);
            $query->where(function ($matches) use ($word) {
                $matches->where('action', 'like', '%'.$word.'%')->orWhere('metadata->details', 'like', '%'.$word.'%');
                if ($word === 'account') {
                    $matches->orWhere('action', 'like', 'user.%')->orWhere('action', 'like', 'verification.provider_%');
                }
            });
        }

        return $query->forProvider($request->user());
    }
}
