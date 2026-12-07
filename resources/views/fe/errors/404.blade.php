<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ htcms_trans('hashtagcms::messages.page_not_found', 'Page not found') }}</title>
    {{-- Self-contained on purpose: a 404 can happen before the site, its theme or its assets are known. --}}
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#0f172a;
            font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased}
        main{width:100%;max-width:40rem;padding:6rem 1.5rem;text-align:center}
        .code{margin:0;font-size:.75rem;font-weight:600;letter-spacing:.2em;text-transform:uppercase;color:#2563eb}
        h1{margin:1rem 0 0;font-size:clamp(2rem,6vw,3rem);line-height:1.1;font-weight:700;letter-spacing:-.02em}
        p.lead{margin:1.5rem auto 0;max-width:34rem;font-size:1rem;line-height:1.6;color:#64748b}
        code{padding:.15rem .4rem;border-radius:.375rem;background:#e2e8f0;color:#334155;font-size:.875em;word-break:break-all}
        .actions{margin-top:2rem;display:flex;flex-wrap:wrap;gap:.75rem;justify-content:center}
        a.btn{display:inline-flex;align-items:center;padding:.75rem 1.5rem;border-radius:.5rem;font-size:.875rem;font-weight:500;text-decoration:none}
        a.primary{background:#0f172a;color:#fff}
        a.primary:hover{background:#1e293b}
        a.ghost{color:#334155;border:1px solid #cbd5e1;background:#fff}
        a.ghost:hover{background:#f1f5f9}
        a.btn:focus-visible{outline:3px solid #93c5fd;outline-offset:2px}
        @media (prefers-color-scheme:dark){
            body{background:#0f172a;color:#f8fafc}
            p.lead{color:#94a3b8}
            code{background:#1e293b;color:#cbd5e1}
            a.primary{background:#f8fafc;color:#0f172a}
            a.primary:hover{background:#e2e8f0}
            a.ghost{background:transparent;color:#cbd5e1;border-color:#334155}
            a.ghost:hover{background:#1e293b}
        }
    </style>
</head>
<body>
    <main>
        <p class="code">404</p>
        <h1>{{ htcms_trans('hashtagcms::messages.page_not_found', 'Page not found') }}</h1>
        <p class="lead">
            {{ htcms_trans('hashtagcms::messages.page_not_found_at', 'Nothing lives at') }}
            <code>/{{ ltrim($path ?? request()->path(), '/') }}</code>.
            {{ htcms_trans('hashtagcms::messages.page_not_found_hint', 'It may have moved, or the link may be wrong.') }}
        </p>
        <div class="actions">
            <a class="btn primary" href="{{ url('/') }}">{{ htcms_trans('hashtagcms::messages.back_to_home', 'Back to the home page') }}</a>
            <a class="btn ghost" href="javascript:history.back()">{{ htcms_trans('hashtagcms::messages.go_back', 'Go back') }}</a>
        </div>
    </main>
</body>
</html>
