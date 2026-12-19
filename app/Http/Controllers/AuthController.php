<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AuditTrailService;
use Google\Auth\AccessToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function showLogin(): View
    {
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));

        return view('auth.login', [
            'googleClientId' => $clientId,
            'googleSocialiteReady' => $clientId !== '' && $clientSecret !== '',
            'googleGisReady' => $clientId !== '' && $clientSecret === '',
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => 'The provided credentials do not match our audit directory.',
                ]);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Your account is currently suspended. Contact an Audit Administrator.',
                ]);
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        if (! $user->canTogglePiiMasking()) {
            $request->session()->put('audit_pii_masked', true);
        }

        $this->auditTrail->record('LOGIN', 'Password Login', 'auth.session', null, [
            'summary' => 'Signed in via email/password',
            'method' => 'password',
        ], $user, $request);

        return redirect()->intended(route('overview.exposure'));
    }

    public function redirectToGoogle(Request $request): RedirectResponse
    {
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));

        if ($clientId === '' || $clientSecret === '') {
            return redirect()->route('login')->withErrors([
                'google' => 'Full Google OAuth redirect requires GOOGLE_CLIENT_SECRET in .env. Use the Google Sign-In button on the login page or add GOOGLE_CLIENT_SECRET.',
            ]);
        }

        return Socialite::driver('google')
            ->redirectUrl($this->resolveGoogleRedirectUri($request))
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function handleGoogleCallback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in was cancelled or denied ('.$request->query('error').').',
            ]);
        }

        try {
            $googleUser = Socialite::driver('google')
                ->redirectUrl($this->resolveGoogleRedirectUri($request))
                ->user();
        } catch (Throwable $e) {
            Log::error('Google OAuth callback failed', [
                'error' => $e->getMessage(),
                'redirect_uri' => $this->resolveGoogleRedirectUri($request),
            ]);

            $detail = config('app.debug') ? ' ('.$e->getMessage().')' : '';

            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in could not be completed'.$detail.'. Check Authorized Redirect URI: '.$this->resolveGoogleRedirectUri($request),
            ]);
        }

        $email = $googleUser->getEmail();
        if (! $email) {
            return redirect()->route('login')->withErrors([
                'google' => 'Google account did not return an email address.',
            ]);
        }

        return $this->completeGoogleSignIn(
            request: $request,
            googleId: (string) $googleUser->getId(),
            email: $email,
            name: (string) ($googleUser->getName() ?: Str::before($email, '@')),
            avatar: $googleUser->getAvatar(),
            method: 'google_oauth',
        );
    }

    /**
     * Handle Google Identity Services (Sign In With Google) JWT credential callback.
     * Cryptographically verifies the Google ID token using google/auth against GOOGLE_CLIENT_ID.
     */
    public function handleGoogleIdToken(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'credential' => ['required', 'string'],
        ]);

        $clientId = trim((string) config('services.google.client_id', ''));
        if ($clientId === '') {
            return redirect()->route('login')->withErrors([
                'google' => 'GOOGLE_CLIENT_ID is not configured in .env.',
            ]);
        }

        try {
            $verifier = new AccessToken;
            $payload = $verifier->verify($validated['credential'], [
                'audience' => $clientId,
            ]);
        } catch (Throwable $e) {
            Log::error('Google ID token verification failed', ['error' => $e->getMessage()]);
            $payload = false;
        }

        if (! is_array($payload) || empty($payload['email']) || empty($payload['sub'])) {
            return redirect()->route('login')->withErrors([
                'google' => 'Google identity verification failed. Please try signing in again.',
            ]);
        }

        if (isset($payload['email_verified']) && ! $payload['email_verified']) {
            return redirect()->route('login')->withErrors([
                'google' => 'Your Google account email must be verified to sign in.',
            ]);
        }

        $email = (string) $payload['email'];
        $name = (string) ($payload['name'] ?? Str::before($email, '@'));
        $avatar = isset($payload['picture']) ? (string) $payload['picture'] : null;

        return $this->completeGoogleSignIn(
            request: $request,
            googleId: (string) $payload['sub'],
            email: $email,
            name: $name,
            avatar: $avatar,
            method: 'google_identity_services',
        );
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $this->auditTrail->record('LOGIN', 'User Signed Out', 'auth.session', null, [
                'summary' => 'Ended authenticated session',
                'method' => 'logout',
            ], $user, $request);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function completeGoogleSignIn(
        Request $request,
        string $googleId,
        string $email,
        string $name,
        ?string $avatar,
        string $method,
    ): RedirectResponse {
        $adminEmails = array_filter(array_map(
            fn (string $e): string => strtolower(trim($e)),
            explode(',', (string) env('GOOGLE_ADMIN_EMAILS', '')),
        ));

        $user = User::where('google_id', $googleId)
            ->orWhere('email', $email)
            ->first();

        if (! $user) {
            $assignedRole = in_array(strtolower($email), $adminEmails, true)
                ? UserRole::Admin
                : UserRole::Viewer;

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'google_id' => $googleId,
                'avatar' => $avatar,
                'role' => $assignedRole,
                'department' => 'Google SSO',
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make(Str::random(40)),
                'last_login_at' => now(),
            ]);
        } else {
            if (! $user->is_active) {
                return redirect()->route('login')->withErrors([
                    'google' => 'Your audit account is inactive. Contact an administrator.',
                ]);
            }

            $user->forceFill([
                'google_id' => $user->google_id ?: $googleId,
                'avatar' => $avatar ?: $user->avatar,
                'last_login_at' => now(),
            ])->save();
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        if (! $user->canTogglePiiMasking()) {
            $request->session()->put('audit_pii_masked', true);
        }

        $this->auditTrail->record('LOGIN', 'Google SSO Login', 'auth.google', null, [
            'summary' => 'Signed in via Google SSO',
            'method' => $method,
        ], $user, $request);

        return redirect()->intended(route('overview.exposure'));
    }

    private function resolveGoogleRedirectUri(Request $request): string
    {
        $configured = trim((string) config('services.google.redirect', ''));

        if ($configured !== '' && Str::startsWith($configured, ['http://', 'https://'])) {
            return $configured;
        }

        return $request->getSchemeAndHttpHost().'/auth/google/callback';
    }
}
