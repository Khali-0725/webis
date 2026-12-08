<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\ChatModerationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Authentication business rules.
 *
 * Controllers never touch Auth:: directly - everything that decides *who* a
 * user is or *whether* they may sign in lives here, so the rules are testable
 * in isolation and cannot drift between endpoints.
 */
class AuthService
{
    /**
     * Create a client or provider account.
     *
     * The role is re-derived from an allowlist here even though the FormRequest
     * already validated it: defence in depth against a future caller that
     * forgets the request class.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data): User
    {
        $role = in_array($data['role'] ?? null, UserRole::selfRegisterable(), true)
            ? UserRole::from($data['role'])
            : UserRole::Client;

        $user = app(OptionalProviderDocuments::class)->register($data, function () use ($data, $role) {
            $user = new User;

            $user->fill([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'], // hashed by the model cast
                'phone' => $data['phone'] ?? null,
            ]);

            // Never mass-assigned - see User::$fillable.
            $user->role = $role;
            $user->status = UserStatus::Active;

            $user->save();

            if ($role === UserRole::Provider) {
                $user->providerProfile()->create([])->forceFill([
                    'agreement_accepted_at' => now(),
                    'agreement_version' => '1',
                ])->save();
            }

            return $user;
        });

        // A mail-provider hiccup must never undo a successful registration -
        // the account already exists at this point, and the verification
        // email can always be resent via POST /auth/email/verification-notification.
        try {
            event(new Registered($user));
        } catch (Throwable $e) {
            Log::warning('Registration succeeded but the verification email failed to send.', [
                'user_id' => $user->id,
                'exception' => $e->getMessage(),
            ]);
        }

        return $user;
    }

    /**
     * Start a stateful (cookie) session.
     *
     * @throws DomainException on bad credentials or a suspended account
     */
    public function login(Request $request, string $email, string $password, bool $remember = false): User
    {
        // Persistent remember-me cookies could silently recreate an idle session.
        if (! Auth::guard('web')->attempt(['email' => $email, 'password' => $password], false)) {
            // Deliberately identical message for "no such user" and "wrong password"
            // so the endpoint cannot be used to enumerate registered emails.
            $provider = User::where('email', $email)->where('role', UserRole::Provider->value)->first();
            if ($provider) {
                \App\Support\AuditLogger::provider($provider, 'login_failed', request: $request);
            }
            throw new DomainException('These credentials do not match our records.', 422, [
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        return $this->establishSession($request, $user);
    }

    /**
     * Sign in with an already-verified Google identity, creating the account
     * first if this email has never signed up.
     *
     * Google having verified the email is what makes it safe to silently
     * link `$google['sub']` onto a pre-existing password account that shares
     * it, rather than erroring with "email already taken" - it is the same
     * person proving ownership a second, stronger way.
     *
     * @param  array{sub: string, email: string, given_name: string, family_name: string}  $google
     * @param  string|null  $role  Required only to create a *new* account (the
     *                             Register page passes it; the Login page
     *                             does not, since login must never invent a
     *                             role for a stranger).
     * @return array{user: User, created: bool}
     *
     * @throws DomainException on a suspended account, or a login-page attempt
     *                         with no matching account yet
     */
    public function loginWithGoogle(Request $request, array $google, ?string $role = null, ?string $password = null, array $documents = []): array
    {
        $user = User::where('google_id', $google['sub'])
            ->orWhere('email', $google['email'])
            ->first();

        $created = $user === null;

        if ($user === null) {
            // A deleted Google account must not block a fresh registration.
            // Keep its historical row for audit, but release its unique
            // identity fields so the new account can use the selected role.
            User::onlyTrashed()
                ->where(fn ($q) => $q->where('google_id', $google['sub'])->orWhere('email', $google['email']))
                ->get()
                ->each(function (User $deleted) {
                    $deleted->forceFill([
                        'email' => 'deleted-'.$deleted->id.'@deleted.webis.invalid',
                        'google_id' => null,
                    ])->saveQuietly();
                });

            if (! in_array($role, UserRole::selfRegisterable(), true)) {
                throw new DomainException(
                    'No SERBISYOLINK account is linked to this Google account yet. Create one from the Register page.',
                    422,
                    ['email' => ['No SERBISYOLINK account is linked to this Google account yet. Create one from the Register page.']]
                );
            }

            $user = $this->registerWithGoogle($google, UserRole::from($role), $password, $documents);
        } elseif (! $user->canAccessAccount()) {
            throw DomainException::forbidden(
                $user->getRawOriginal('terminated_at') !== null
                    ? 'This account has been terminated. Please contact the SERBISYOLINK administrator.'
                    : 'This account has been suspended. '.($user->getRawOriginal('suspension_reason') ? 'Reason: '.$user->getRawOriginal('suspension_reason') : 'Please contact the SERBISYOLINK administrator.')
            );
        } elseif ($role !== null && $user->role->value !== $role) {
            throw new DomainException(
                'This Google account is already registered as a '.$user->role->label().'. Use a different Google account for the other role.',
                422,
                    ['role' => ['This Google account already has a different SERBISYOLINK role.']]
            );
        } elseif ($user->google_id === null) {
            // First "Continue with Google" on a pre-existing password
            // account - link it rather than blocking on "email taken".
            $user->forceFill(['google_id' => $google['sub']])->saveQuietly();
        }

        // Unlike login(), nothing has authenticated the guard yet - there was
        // no password to Auth::attempt() against.
        Auth::guard('web')->login($user);

        return ['user' => $this->establishSession($request, $user), 'created' => $created];
    }

    /**
     * Handles register with google for auth. It groups changes in a database transaction, saves changes through the database or model layer. Receives $google, $role, $password.
     *
     * @param  array{sub: string, email: string, given_name: string, family_name: string}  $google
     */
    private function registerWithGoogle(array $google, UserRole $role, ?string $password, array $documents): User
    {
        if (app(ChatModerationService::class)->containsProfanity($google['given_name'])
            || app(ChatModerationService::class)->containsProfanity($google['family_name'])) {
            throw new DomainException(
                'This Google profile name contains language that is not allowed.',
                422,
                ['name' => ['This Google profile name contains language that is not allowed.']]
            );
        }

        $user = app(OptionalProviderDocuments::class)->register($documents, function () use ($google, $role, $password) {
            $user = new User;

            $user->fill([
                'first_name' => $google['given_name'],
                'last_name' => $google['family_name'],
                'email' => $google['email'],
                'password' => $password ?: Str::random(40),
            ]);

            $user->google_id = $google['sub'];
            $user->password_setup_required = $password === null;
            $user->role = $role;
            $user->status = UserStatus::Active;
            // Google already verified this address; asking WEBIS to re-verify
            // an email Google just vouched for would only add friction.
            $user->email_verified_at = now();

            $user->save();

            if ($role === UserRole::Provider) {
                $user->providerProfile()->create([])->forceFill([
                    'agreement_accepted_at' => now(),
                    'agreement_version' => '1',
                ])->save();
            }

            return $user;
        });

        event(new Registered($user));

        return $user;
    }

    /**
     * Shared tail of every sign-in path: suspension check, session-fixation
     * guard, and the last-login stamp.
     *
     * @throws DomainException when the account is suspended
     */
    private function establishSession(Request $request, User $user): User
    {
        if (! $user->canAccessAccount()) {
            $this->logout($request);

            throw DomainException::forbidden(
                $user->getRawOriginal('terminated_at') !== null
                    ? 'This account has been terminated. Please contact the SERBISYOLINK administrator.'
                    : 'This account has been suspended. '.($user->getRawOriginal('suspension_reason') ? 'Reason: '.$user->getRawOriginal('suspension_reason') : 'Please contact the SERBISYOLINK administrator.')
            );
        }

        // Rotate the session ID to close session-fixation attacks.
        // Token-based (non-stateful) callers have no session to rotate.
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('webis.last_user_activity', now()->timestamp);
        }

        $user->forceFill([
            'last_login_at' => now(),
            'last_seen_at' => now(),
            'last_login_ip' => $request->ip(),
            'active_session_id' => $request->hasSession() ? $request->session()->getId() : null,
        ])->saveQuietly();
        \App\Support\AuditLogger::provider($user, 'login', request: $request);

        return $user;
    }

    /**
     * End the session and invalidate the cookie.
     */
    public function logout(Request $request): void
    {
        $user = Auth::guard('web')->user();
        if ($user && $request->hasSession() && $user->getRawOriginal('active_session_id') === $request->session()->getId()) {
            $user->forceFill(['active_session_id' => null, 'last_seen_at' => null])->saveQuietly();
        }
        if ($user) {
            \App\Support\AuditLogger::provider($user, 'logout', request: $request);
        }
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
