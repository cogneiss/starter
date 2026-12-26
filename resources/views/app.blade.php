<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- The Vite dev client stamps this nonce on the styles it injects, so the CSP admits them --}}
        <meta property="csp-nonce" nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        {{-- Inline style so the organization's derived palette is in force on
             the first paint. Shipped as a prop it would arrive after it, and
             the reader would watch the interface change colour. --}}
        <style nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
            :root {
@foreach ($brand['light'] ?? [] as $token => $value)
                --brand-{{ $token }}: {{ $value }};
@endforeach
            }

            html.dark {
@foreach ($brand['dark'] ?? [] as $token => $value)
                --brand-{{ $token }}: {{ $value }};
@endforeach
            }
@if (! empty($brandAliases))

            html:root {
@foreach ($brandAliases as $token => $value)
                --{{ $token }}: {{ $value }};
@endforeach
            }
@endif
        </style>

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
