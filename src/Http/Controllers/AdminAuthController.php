<?php

namespace HashtagCms\Http\Controllers;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use HashtagCms\Notifications\AdminResetPassword;

/**
 * The admin panel's own sign-in page at {admin}/login, with forgot and reset password, as in the Java edition.
 * Only Staff accounts can sign in here; the website's /login stays as it is.
 */
class AdminAuthController extends Controller
{
    public const FAILED = 'These credentials do not match our records.';
    public const DENIED = "This account can't sign in to the admin panel.";
    public const RESET_LINK_MAYBE_SENT = 'If that e-mail address is registered, we have e-mailed a password reset link.';

    public function login(Request $request)
    {
        if ($this->signedInStaff()) {
            return redirect($this->adminUrl('dashboard'));
        }

        return $this->page('login', [
            'redirect' => $this->safeRedirect($request->query('redirect')),
            'status' => session('status') ?? ($request->has('logout') ? 'You have been signed out.' : null),
            'error' => session('error') ?? ($request->has('denied') ? self::DENIED : null),
        ]);
    }

    public function authenticate(Request $request)
    {
        $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = Str::transliterate(Str::lower((string) $request->input('email')) . '|' . $request->ip() . '|admin');
        $back = redirect($this->adminUrl('login'))->withInput($request->only('email', 'remember', 'redirect'));

        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout($request));
            $seconds = RateLimiter::availableIn($key);

            return $back->with('error', trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]));
        }

        $credentials = $request->only('email', 'password');
        $provider = Auth::guard()->getProvider();
        $user = $provider->retrieveByCredentials(['email' => $credentials['email']]);
        if ($user === null || !$provider->validateCredentials($user, $credentials)) {
            RateLimiter::hit($key, 60);

            return $back->with('error', self::FAILED);
        }
        if (($user->user_type ?? null) !== 'Staff') {
            RateLimiter::hit($key, 60);

            return $back->with('error', self::DENIED);
        }

        RateLimiter::clear($key);
        Auth::guard()->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect($this->safeRedirect($request->input('redirect')) ?? $this->adminUrl('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($this->adminUrl('login'))->with('status', 'You have been signed out.');
    }

    public function forgot()
    {
        if ($this->signedInStaff()) {
            return redirect($this->adminUrl('dashboard'));
        }

        return $this->page('forgot', ['status' => session('status'), 'error' => session('error')]);
    }

    public function sendLink(Request $request)
    {
        $email = trim((string) $request->input('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect($this->adminUrl('password/forgot'))->with('error', 'Please enter a valid e-mail address.');
        }
        // Staff only, and the same answer whatever happened, so the form doesn't tell which e-mails are registered.
        try {
            Password::broker()->sendResetLink(['email' => $email], function ($user, $token) {
                if (($user->user_type ?? null) === 'Staff') {
                    $user->notify(new AdminResetPassword($token));
                }
            });
        } catch (\Throwable $e) {
            logger()->error('Admin password reset e-mail not sent: ' . $e->getMessage());
        }

        return redirect($this->adminUrl('password/forgot'))->with('status', self::RESET_LINK_MAYBE_SENT);
    }

    public function resetForm(Request $request, string $token)
    {
        if ($this->signedInStaff()) {
            return redirect($this->adminUrl('dashboard'));
        }

        return $this->page('reset', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'error' => session('error'),
        ]);
    }

    public function reset(Request $request)
    {
        $token = (string) $request->input('token', '');
        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $backToForm = redirect($this->adminUrl('password/reset/' . rawurlencode($token)) . '?email=' . rawurlencode($email));

        if ($token === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            return $backToForm->with('error', 'Please provide a valid e-mail and a password of at least 6 characters.');
        }
        if ($password !== (string) $request->input('password_confirmation')) {
            return $backToForm->with('error', 'Passwords do not match.');
        }

        $response = Password::broker()->reset(
            ['email' => $email, 'password' => $password, 'password_confirmation' => $password, 'token' => $token],
            function ($user, $password) {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
                // A new password ends the user's other sign-ins: their API tokens too.
                if (method_exists($user, 'tokens')) {
                    $user->tokens()->delete();
                }
                event(new PasswordReset($user));
            }
        );

        if ($response === Password::PASSWORD_RESET) {
            return redirect($this->adminUrl('login'))->with('status', 'Your password has been reset. You can now sign in.');
        }

        // A wrong e-mail is answered like a bad token, so the form doesn't tell which e-mails are registered.
        return $backToForm->with('error', 'This password reset link is invalid or has expired. Please request a new one.');
    }

    private function page(string $mode, array $data)
    {
        return view(htcms_admin_config('theme') . '.auth.index',
            array_merge(['mode' => $mode, 'siteName' => config('app.name', 'HashtagCMS')], $data));
    }

    private function signedInStaff(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->user_type ?? null) === 'Staff';
    }

    /** {admin base path}/{path} as an absolute URL. */
    private function adminUrl(string $path = ''): string
    {
        return url(rtrim('/' . trim((string) htcms_admin_config('base_path'), '/'), '/') . ($path !== '' ? '/' . $path : ''));
    }

    /** A same-site path only (no scheme, host or //), so the form can't send anyone elsewhere. */
    private function safeRedirect(?string $target): ?string
    {
        $target = trim((string) $target);
        if ($target === '' || !str_starts_with($target, '/') || str_starts_with($target, '//') || str_contains($target, '\\')) {
            return null;
        }

        return $target;
    }
}
