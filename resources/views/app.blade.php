<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      @class(['dark'=> ($appearance ?? 'system') == 'dark'])>

<head>
    <meta charset="utf-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <meta name="csrf-token"
          content="{{ csrf_token() }}">
    <meta name="application-name"
          content="{{ config('app.name', 'Black Gallery') }}">
    <meta name="apple-mobile-web-app-capable"
          content="yes">
    <meta name="apple-mobile-web-app-status-bar-style"
          content="default">
    <meta name="apple-mobile-web-app-title"
          content="{{ config('app.name', 'Black Gallery') }}">
    <meta name="mobile-web-app-capable"
          content="yes">
    <meta name="theme-color"
          content="#000000">
    <meta name="description"
          content="An email client with read receipts built in — see when every message is queued, sent, delivered, and opened.">

    {{-- Inline script to detect system dark mode preference and apply it immediately --}}
    <script>
        (function() {
            const appearance = '{{ $appearance ?? 'system' }}';

            if (appearance === 'system') {
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                if (prefersDark) {
                    document.documentElement.classList.add('dark');
                }
            }
        })();
    </script>

    {{-- Inline style to set the HTML background color based on our theme in app.css --}}
    <style>
        html {
            background-color: oklch(1 0 0);
        }

        html.dark {
            background-color: oklch(0.145 0 0);
        }

        /* The logo, name and spinner below show until the app draws its first page */
        #app-loading {
            position: fixed;
            inset: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 16px;
            color: oklch(0.556 0 0);
            pointer-events: none;
        }

        #app-loading img {
            width: 72px;
            height: 72px;
            border-radius: 16px;
        }

        #app-loading p {
            margin: 0 0 8px;
            font-family: system-ui, sans-serif;
            font-size: 20px;
            font-weight: 600;
            color: oklch(0.145 0 0);
        }

        html.dark #app-loading p {
            color: oklch(0.985 0 0);
        }

        #app-loading svg {
            width: 72px;
            height: 72px;
            animation: app-loading-spin 1s linear infinite;
            color: #000000;
        }

        html.dark #app-loading svg {
            color: #ffffff;
        }

        #app:has(> *) ~ #app-loading {
            display: none;
        }

        @keyframes app-loading-spin {
            to {
                transform: rotate(360deg);
            }
        }
    </style>

    <link rel="icon"
          href="/favicon.ico"
          sizes="any">
    <link rel="icon"
          href="/favicon.svg"
          type="image/svg+xml">
    <link rel="apple-touch-icon"
          href="/apple-touch-icon.png">
    <link rel="manifest"
          href="/manifest.webmanifest">

    <link rel="preconnect"
          href="https://fonts.bunny.net">
    {{-- Loaded without holding up the first paint: a stylesheet on another host
         can stall after the phone sat idle, and the page shows nothing until it arrives --}}
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600"
          rel="stylesheet"
          media="print"
          onload="this.media='all'" />

    {{-- Reloads if the app still hasn't drawn anything 15 seconds after the page
         opened (for example a request that stalled after the phone sat idle), at
         most twice per tab, so it doesn't stay on a blank screen. Counted from the
         page opening, not its load event, which a stalled request holds back --}}
    <script>
        setTimeout(function() {
            try {
                if (document.getElementById('app')?.childElementCount) {
                    sessionStorage.removeItem('blank-screen-reloads');

                    return;
                }

                var reloads = Number(sessionStorage.getItem('blank-screen-reloads')) || 0;

                if (reloads >= 2) {
                    return;
                }

                sessionStorage.setItem('blank-screen-reloads', String(reloads + 1));
            } catch (e) {
                return;
            }

            location.reload();
        }, 15000);
    </script>

    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])

    @php
    $user = request()->user();
    $errorBag = session('errors');
    $validationErrors = $errorBag?->getBag('default')->getMessages() ?? [];
    $flattenedErrors = [];

    foreach ($validationErrors as $field => $messages) {
    $flattenedErrors[$field] = $messages[0] ?? 'Invalid value.';
    }

    $sharedProps = [
    'name' => config('app.name'),
    'auth' => [
    'user' => $user
    ? [
    ...$user->toArray(),
    'avatar' => $user->avatar,
    // 'two_factor_enabled' => $user->hasTwoFactorEnabled(),
    ]
    : null,
    ],
    'sidebarOpen' => !request()->hasCookie('sidebar_state') || request()->cookie('sidebar_state') === 'true',
    'status' => session('status'),
    'flash' => [
    'toast' => session('flash.toast'),
    ],
    'errors' => $flattenedErrors,
    ];

    $spaPage = [
    'component' => $component ?? 'welcome',
    'props' => array_merge($sharedProps, $props ?? []),
    'url' => request()->getRequestUri(),
    ];
    @endphp

    <script>
        window.__SPA_PAGE__ = @json($spaPage);
    </script>

    <title>{{ config('app.name', 'Laravel') }}</title>
</head>

<body class="font-sans antialiased">
    <div id="app"></div>

    {{-- Shown until the app draws its first page (hidden by the style in the
         head once #app has content), so a slow load shows the app's logo, name
         and a spinner instead of an empty screen --}}
    <div id="app-loading"
         role="status"
         aria-label="Loading">
        <img src="/android-chrome-192x192.png"
             alt=""
             width="72"
             height="72">
        <p>{{ config('app.name') }}</p>
        <svg xmlns="http://www.w3.org/2000/svg"
             viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="2"
             stroke-linecap="round"
             stroke-linejoin="round">
            <path d="M21 12a9 9 0 1 1-6.219-8.56" />
        </svg>
    </div>
</body>

</html>