<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\SuspensionAppeal;
use App\Models\User;
use App\Notifications\AccountEventNotification;
use App\Support\Api\ApiResponse;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Handles suspension appeal API requests and returns responses to the React application.
 */
class SuspensionAppealController extends Controller
{
    /**
     * Handles authenticate credentials for suspension appeal. Receives $data.
     */
    private function authenticateCredentials(array $data): User
    {
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw DomainException::forbidden('These credentials cannot be used to access an appeal.');
        }
        return $user;
    }

    /**
     * Creates a suspension appeal record from the submitted input. It uses validated input, groups
     * changes in a database transaction, locks rows while the transaction is active, reads
     * matching records, saves changes through the database or model layer. Receives $request.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'explanation' => ['required', 'string', 'min:20', 'max:3000'],
        ]);
        $user = $this->authenticateCredentials($data);
        $appeal = DB::transaction(function () use ($data, $request, $user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->status !== UserStatus::Suspended || $user->terminated_at !== null) {
                throw DomainException::conflict('This account has no active suspension to appeal.');
            }
            $suspensionAt = $user->suspended_at ?? $user->updated_at;
            if (SuspensionAppeal::where('user_id', $user->id)
                ->where('suspended_at', $suspensionAt)->where('status', 'pending')->exists()) {
                throw DomainException::conflict('An appeal for this suspension is already under review.');
            }
            $appeal = SuspensionAppeal::create([
                'user_id' => $user->id,
                'suspended_at' => $suspensionAt,
                'explanation' => $data['explanation'],
            ]);
            AuditLogger::record($user, 'suspension.appealed', $appeal, [], $request);
            return $appeal;
        });

        User::whereIn('role', [UserRole::Admin->value, UserRole::SuperAdmin->value])
            ->where('status', UserStatus::Active->value)
            ->get()
            ->each(fn (User $admin) => $admin->notify(new AccountEventNotification(
                'suspension.appeal_submitted',
                "A new suspension appeal from {$user->full_name} is awaiting review.",
                '/admin/appeals',
            )));

        return ApiResponse::created(['id' => $appeal->id, 'status' => 'pending'], 'Appeal submitted.');
    }

    /**
     * Handles mine for suspension appeal. It uses validated input, reads matching records, returns
     * the standard API response. Receives $request.
     */
    public function mine(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = $this->authenticateCredentials($data);
        return ApiResponse::ok(SuspensionAppeal::where('user_id', $user->id)->latest()->get([
            'id', 'status', 'created_at', 'decided_at', 'decision_rationale',
        ]));
    }

    /**
     * Lists suspension appeal records for the caller. It reads matching records, returns the
     * standard API response. Receives $request.
     */
    public function index(Request $request): JsonResponse
    {
        $appeals = SuspensionAppeal::with('user:id,first_name,last_name,email')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest()->paginate(min($request->integer('per_page', 20), 50));
        return ApiResponse::paginated($appeals);
    }

    /**
     * Handles decide for suspension appeal. It uses validated input, groups changes in a database
     * transaction, locks rows while the transaction is active, reads matching records, saves
     * changes through the database or model layer. Receives $request, $appealId.
     */
    public function decide(Request $request, int $appealId): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
        ]) + \App\Support\DecisionReason::read($request, \App\Support\DecisionReason::APPEAL, 'rationale', 3000, 10);
        DB::transaction(function () use ($request, $appealId, $data) {
            $appeal = SuspensionAppeal::whereKey($appealId)->lockForUpdate()->firstOrFail();
            if ($appeal->status !== 'pending') throw DomainException::conflict('This appeal has already been decided.');
            $user = User::whereKey($appeal->user_id)->lockForUpdate()->firstOrFail();
            $appeal->forceFill([
                'status' => $data['decision'], 'decided_by' => $request->user()->id,
                'decided_at' => now(), 'decision_rationale' => $data['rationale'],
            ])->save();
            if ($data['decision'] === 'approved' && $user->status === UserStatus::Suspended && $user->terminated_at === null
                && ($user->suspended_at ?? $user->updated_at)?->equalTo($appeal->suspended_at)) {
                $user->forceFill([
                    'status' => UserStatus::Active, 'suspended_until' => null,
                    'suspension_reason' => null, 'suspension_basis' => null,
                ])->save();
            }
            AuditLogger::record($request->user(), 'suspension.appeal_decided', $appeal, $data, $request);
        });
        return ApiResponse::ok(['status' => $data['decision']], 'Appeal decided.');
    }
}
