<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Exceptions\DomainException;
use App\Models\SystemSetting;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Handles settings API requests and returns responses to the React application.
 */
class SettingsController extends Controller
{
    private const KNOWN_KEYS = [
        'platform.name',
        'booking.min_lead_hours',
        'booking.max_advance_days',
        'platform.announcement',
    ];

    /**
     * Lists settings records for the caller. It reads matching records, returns the standard API
     * response.
     */
    public function index(): JsonResponse
    {
        $settings = SystemSetting::query()->get(['key', 'value', 'group', 'description']);

        return ApiResponse::ok($settings);
    }

    /**
     * Applies the requested settings changes. It uses validated input, reads matching records,
     * saves changes through the database or model layer, records an audit entry, returns the
     * standard API response. Receives $request.
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.key' => ['required', Rule::in(self::KNOWN_KEYS)],
            'settings.*.value' => ['present'],
        ]);

        if (! $request->user()->isSuperAdmin()
            && array_intersect(['platform.announcement', 'platform.name'], array_column($data['settings'], 'key'))) {
            throw DomainException::forbidden('Only a Super Administrator may change public content.');
        }

        foreach ($data['settings'] as $index => $entry) {
            validator($data, [
                "settings.$index.value" => $entry['key'] === 'platform.announcement'
                    ? ['nullable', 'string', 'max:500']
                    : ['required'],
            ])->validate();
        }

        foreach ($data['settings'] as $entry) {
            SystemSetting::updateOrCreate(
                ['key' => $entry['key']],
                [
                    'value' => $entry['key'] === 'platform.announcement' ? ($entry['value'] ?? '') : $entry['value'],
                    'updated_by' => $request->user()->id,
                ],
            );
        }

        AuditLogger::record($request->user(), 'settings.updated', null, [
            'keys' => array_column($data['settings'], 'key'),
        ], $request);

        return ApiResponse::ok(
            SystemSetting::query()->get(['key', 'value', 'group', 'description']),
            'Settings updated.'
        );
    }
}
