@php
    $adminBase = rtrim('/' . trim((string) htcms_admin_config('base_path'), '/'), '/');
    $heading = $mode === 'login' ? 'Sign in to the admin' : ($mode === 'reset' ? 'Choose a new password' : 'Reset your password');
@endphp
<!DOCTYPE html>
<html lang="{{ config('app.locale') }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="shortcut icon" href="{{ htcms_admin_asset('img/favicon.png') }}">
    <title>{{ $mode === 'login' ? 'Sign in' : 'Reset password' }} - {{ $siteName }} Admin</title>
    <link rel="stylesheet" href="{{ htcms_admin_asset('css/app.css') }}">
    <style>
        .auth-wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; }
        .auth-card { width: 100%; max-width: 26rem; }
        .auth-input { width: 100%; padding: .625rem .75rem; border: 1px solid #cbd5e1; border-radius: .5rem;
                      font-size: .875rem; background: #fff; color: #0f172a; box-sizing: border-box; }
        .auth-input:focus { outline: 2px solid #6366f1; outline-offset: 0; border-color: #6366f1; }
        .auth-button { width: 100%; padding: .625rem .75rem; border: 0; border-radius: .5rem; cursor: pointer;
                       font-size: .875rem; font-weight: 600; color: #fff; background: #4f46e5; }
        .auth-button:hover { background: #4338ca; }
        .auth-label { display: block; font-size: .875rem; font-weight: 500; color: #334155; margin-bottom: .375rem; }
        .auth-link { color: #4f46e5; font-size: .875rem; text-decoration: none; }
        .auth-link:hover { text-decoration: underline; }
        .auth-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .auth-check { display: flex; align-items: center; gap: .5rem; font-size: .875rem; color: #475569; }
        .auth-note { padding: .75rem 1rem; border-radius: .5rem; font-size: .875rem; }
    </style>
</head>
<body class="h-full antialiased text-slate-900">
<main class="auth-wrap">
    <div class="auth-card">
        <div class="mb-6" style="text-align:center">
            <img src="{{ htcms_admin_asset('img/logo.png') }}" alt="HashtagCMS" height="64"
                 style="display:inline-block;height:64px;width:auto" onerror="this.style.display='none'">
            <h1 class="text-2xl font-bold text-slate-900" style="margin:.75rem 0 .25rem">{{ $heading }}</h1>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-8 space-y-5">
            @if(!empty($status))
                <div class="auth-note bg-emerald-50 text-emerald-700" role="status">{{ $status }}</div>
            @endif
            @if(!empty($error))
                <div class="auth-note bg-rose-50 text-rose-700" role="alert">{{ $error }}</div>
            @endif
            @if($errors->any())
                <div class="auth-note bg-rose-50 text-rose-700" role="alert">{{ $errors->first() }}</div>
            @endif

            @if($mode === 'login')
                <form method="post" action="{{ url($adminBase . '/login') }}" class="space-y-5">
                    @csrf
                    @php $back = old('redirect', $redirect ?? null); @endphp
                    @if(!empty($back))
                        <input type="hidden" name="redirect" value="{{ $back }}">
                    @endif
                    <div>
                        <label class="auth-label" for="email">E-mail</label>
                        <input class="auth-input" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                    </div>
                    <div>
                        <label class="auth-label" for="password">Password</label>
                        <input class="auth-input" id="password" name="password" type="password" autocomplete="current-password" required>
                    </div>
                    <div class="auth-row">
                        <label class="auth-check"><input type="checkbox" name="remember" value="on" @checked(old('remember'))> Remember me</label>
                        <a class="auth-link" href="{{ url($adminBase . '/password/forgot') }}">Forgot your password?</a>
                    </div>
                    <button class="auth-button" type="submit">Sign in</button>
                </form>
            @elseif($mode === 'forgot')
                <form method="post" action="{{ url($adminBase . '/password/email') }}" class="space-y-5">
                    @csrf
                    <p class="text-sm text-slate-500">Enter your e-mail and we'll send you a link to choose a new password.</p>
                    <div>
                        <label class="auth-label" for="forgot-email">E-mail</label>
                        <input class="auth-input" id="forgot-email" name="email" type="email" autocomplete="username" required autofocus>
                    </div>
                    <button class="auth-button" type="submit">Send reset link</button>
                    <p style="text-align:center"><a class="auth-link" href="{{ url($adminBase . '/login') }}">Back to sign in</a></p>
                </form>
            @else
                <form method="post" action="{{ url($adminBase . '/password/reset') }}" class="space-y-5">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <div>
                        <label class="auth-label" for="reset-email">E-mail</label>
                        <input class="auth-input" id="reset-email" name="email" type="email" value="{{ $email }}" autocomplete="username" required>
                    </div>
                    <div>
                        <label class="auth-label" for="reset-password">New password</label>
                        <input class="auth-input" id="reset-password" name="password" type="password" minlength="6" autocomplete="new-password" required>
                    </div>
                    <div>
                        <label class="auth-label" for="reset-confirm">Confirm new password</label>
                        <input class="auth-input" id="reset-confirm" name="password_confirmation" type="password" minlength="6" autocomplete="new-password" required>
                    </div>
                    <button class="auth-button" type="submit">Reset password</button>
                </form>
            @endif
        </div>
    </div>
</main>
</body>
</html>
