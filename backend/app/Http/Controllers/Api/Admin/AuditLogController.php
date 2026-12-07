<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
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
        $provider = $request->user()->isProvider();
        $viewerId = $request->user()->id;

        return response()->streamDownload(function () use ($logs, $provider, $viewerId) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            $columns = $provider ? ['Date & time (Asia/Manila)', 'Action', 'Details', 'Status']
                : ['When (Asia/Manila)', 'Actor', 'Action', 'Subject'];
            if (! $provider) {
                array_push($columns, 'Violation basis', 'Reason category', 'Comment');
            }
            fputcsv($output, $columns, escape: '');

            foreach ($logs->lazyByIdDesc(500) as $log) {
                $entry = $provider ? AuditLogResource::providerEntry($log, $viewerId) : null;
                $actor = $log->actor?->full_name ?? 'System';
                $values = [
                    $log->created_at?->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'),
                    $actor,
                    $log->action,
                    $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : '',
                ];

                if ($entry) {
                    $values = [$values[0], $entry['action_label'], $entry['details'], $entry['status']];
                } else {
                    $metadata = $log->metadata ?? [];
                    foreach (['basis', 'reason_category', 'reason'] as $field) {
                        $values[] = is_scalar($metadata[$field] ?? null) ? $metadata[$field] : '';
                    }
                }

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
        $dateRules = [$export ? 'required' : 'sometimes', 'date_format:Y-m-d'];
        $filters = $request->validate([
            'action' => ['sometimes', 'string', 'max:150'],
            'auditable_type' => ['sometimes', 'string', 'max:150'],
            'from' => $dateRules,
            'to' => $request->filled('from') ? [...$dateRules, 'after_or_equal:from'] : $dateRules,
            'user_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = AuditLog::query()->with('actor')
            ->when($filters['auditable_type'] ?? null, fn ($query, $type) => $query->where('auditable_type', 'like', "%{$type}%"))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=',
                CarbonImmutable::parse($from, 'Asia/Manila')->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<',
                CarbonImmutable::parse($to, 'Asia/Manila')->addDay()->startOfDay()->utc()));

        foreach (preg_split('/\s+/', trim($filters['action'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $word = strtolower($word);
            $query->where(function ($matches) use ($word, $request) {
                $matches->where('action', 'like', '%'.$word.'%');
                if ($request->user()->isProvider()) {
                    $matches->orWhere('metadata->details', 'like', '%'.$word.'%');
                    if ($word === 'account') {
                        $matches->orWhere('action', 'like', 'user.%')->orWhere('action', 'like', 'verification.provider_%');
                    }
                }
            });
        }

        if ($request->user()->isProvider()) {
            return $query->forProvider($request->user());
        }

        return $query->when($filters['user_id'] ?? null, fn ($query, $id) => $query
            ->where('auditable_type', User::class)->where('auditable_id', $id));
    }
}
