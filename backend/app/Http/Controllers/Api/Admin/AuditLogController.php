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

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $logs = $this->filteredLogs($request)->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(max(1, min(100, $request->integer('per_page', 20))));

        return ApiResponse::paginated($logs, AuditLogResource::class);
    }

    public function export(Request $request): StreamedResponse
    {
        $logs = $this->filteredLogs($request, true);
        $provider = $request->user()->isProvider();
        $viewerId = $request->user()->id;

        return response()->streamDownload(function () use ($logs, $provider, $viewerId) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            $columns = ['When (Asia/Manila)', 'Actor', 'Action', 'Subject'];
            if (! $provider) {
                array_push($columns, 'Violation basis', 'Reason category', 'Comment');
            }
            fputcsv($output, $columns, escape: '');

            foreach ($logs->lazyByIdDesc(500) as $log) {
                $actor = $provider
                    ? ($log->actor_id === $viewerId ? 'You' : 'Platform')
                    : ($log->actor?->full_name ?? 'System');
                $values = [
                    $log->created_at?->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'),
                    $actor,
                    $log->action,
                    $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : '',
                ];

                if (! $provider) {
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
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', 'like', "%{$action}%"))
            ->when($filters['auditable_type'] ?? null, fn ($query, $type) => $query->where('auditable_type', 'like', "%{$type}%"))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=',
                CarbonImmutable::parse($from, 'Asia/Manila')->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<',
                CarbonImmutable::parse($to, 'Asia/Manila')->addDay()->startOfDay()->utc()));

        if ($request->user()->isProvider()) {
            return $query->where('auditable_type', User::class)
                ->where('auditable_id', $request->user()->id)
                ->whereIn('action', ['user.suspended', 'user.activated', 'user.restored', 'user.termination_restored', 'user.suspension_expired']);
        }

        return $query->when($filters['user_id'] ?? null, fn ($query, $id) => $query
            ->where('auditable_type', User::class)->where('auditable_id', $id));
    }
}
