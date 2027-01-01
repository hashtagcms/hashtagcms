<!doctype html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Hashtag CMS</title>
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,600" rel="stylesheet" type="text/css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        code {
            border: 1px solid #e6e6e6;
            display: inline;
            background-color: #f2f2f2;
            text-align: center;
        }

        body {
            background: #fff;
        }

        /* Screensaver Animation */
        @keyframes drift {
            from {
                transform: translateY(0) translateX(0) rotate(0);
            }

            to {
                transform: translateY(-100vh) translateX(20vw) rotate(360deg);
            }
        }

        .star {
            position: fixed;
            background: linear-gradient(to bottom, #3b82f6, #6366f1);
            border-radius: 50%;
            opacity: 0.3;
            pointer-events: none;
            z-index: -10;
            filter: blur(1px);
        }

        /* Different sizes and speeds for parallax */
        .star-1 {
            width: 4px;
            height: 4px;
            animation: drift 25s linear infinite;
        }

        .star-2 {
            width: 8px;
            height: 8px;
            animation: drift 40s linear infinite;
            opacity: 0.2;
        }

        .star-3 {
            width: 12px;
            height: 12px;
            animation: drift 60s linear infinite;
            opacity: 0.1;
        }
    </style>

</head>

<body class="min-h-screen relative overflow-x-hidden">
    <!-- Screensaver Background Particles -->
    @for ($i = 0; $i < 50; $i++)
        <div class="star star-1 shadow-blue-400"
            style="top: {{ rand(0, 100) }}vh; left: {{ rand(0, 100) }}vw; animation-delay: -{{ rand(0, 25) }}s;"></div>
        <div class="star star-2 shadow-indigo-400"
            style="top: {{ rand(0, 100) }}vh; left: {{ rand(0, 100) }}vw; animation-delay: -{{ rand(0, 40) }}s;"></div>
        <div class="star star-3 shadow-blue-400"
            style="top: {{ rand(0, 100) }}vh; left: {{ rand(0, 100) }}vw; animation-delay: -{{ rand(0, 60) }}s;"></div>
    @endfor

    <div class="max-w-2xl mx-auto py-12 px-4 sm:px-6 lg:px-8 relative z-10" id="app">
        @php
            $siteInfo->domain = request()->getSchemeAndHttpHost();
            // Counts installs: see resources/assets/js/installer/tracking.js. HASHTAGCMS_INSTALL_TRACKING=false turns it off.
            $tracking = config('hashtagcms.installer.tracking', true) ? json_encode([
                'amplitude' => 'f161277b936cf071b24095fe5299094e',
                'google' => 'G-CQNZRL6S2G',
                'version' => config('hashtagcmscommon.version'),
            ]) : '';
        @endphp
        <site-installer data-site-info="{{json_encode($siteInfo)}}" data-is-installed="{{$isInstalled}}"
            data-needs-db-setup="{{isset($needsDbSetup) && $needsDbSetup ? '1' : '0'}}" data-tracking="{{$tracking}}"></site-installer>
        @if($tracking !== '')
            <p class="mt-6 text-center text-xs text-gray-500">
                To count installs, this page tells the makers of HashtagCMS that it was opened, and this site's name, address
                and version when the install finishes. Your own name, e-mail and password are not sent.
                To turn this off, set <code>HASHTAGCMS_INSTALL_TRACKING=false</code> in <code>.env</code> and reload.
            </p>
        @endif
    </div>
    {{-- Before the assets are published (no "php artisan cms:install"), the script is served from the package. --}}
    <script async src="{{ file_exists(public_path('assets/hashtagcms/installer/js/installer.js')) ? asset('assets/hashtagcms/installer/js/installer.js') : url('install/installer.js') }}"></script>


</body>

</html>