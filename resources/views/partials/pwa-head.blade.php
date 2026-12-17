{{-- Généré par "php artisan pwa:assets" (icônes) et vite-plugin-pwa (manifest + service worker) --}}
<link rel="manifest" href="/build/manifest.webmanifest">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/icons/favicon-32.png" sizes="32x32" type="image/png">
<link rel="icon" href="/icons/favicon-48.png" sizes="48x48" type="image/png">

{{-- iOS / iPadOS --}}
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
<meta name="application-name" content="{{ config('app.name') }}">
@foreach (\App\Console\Commands\GeneratePwaAssets::SPLASH_SCREENS as [$w, $h, $dw, $dh, $ratio])
    <link rel="apple-touch-startup-image" href="/splash/apple-splash-{{ $w }}-{{ $h }}.png"
        media="screen and (device-width: {{ $dw }}px) and (device-height: {{ $dh }}px) and (-webkit-device-pixel-ratio: {{ $ratio }}) and (orientation: portrait)">
@endforeach

{{-- Notifications push : clé publique VAPID (la clé privée reste sur le serveur) --}}
@if (config('webpush.vapid.public_key'))
    <meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
@endif
