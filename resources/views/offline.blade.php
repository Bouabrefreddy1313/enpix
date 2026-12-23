<!DOCTYPE html>
<html lang="fr-CI" class="bg-page">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#FFFFFF">
    <meta name="robots" content="noindex">
    <title>Hors ligne · {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/icons/favicon-32.png" sizes="32x32" type="image/png">
    {{-- Page précachée par le service worker : uniquement la feuille de style (elle aussi en cache) --}}
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-dvh flex-col items-center justify-center bg-page px-6 py-12 text-center font-sans text-navy antialiased">
    <svg class="mb-8 h-48 w-auto max-w-full" viewBox="0 0 240 190" fill="none" role="img" aria-label="Maison sans connexion">
        <ellipse cx="120" cy="172" rx="88" ry="10" fill="#E8EFFF"/>
        {{-- Maison --}}
        <path d="M52 92 120 40l68 52v70a8 8 0 0 1-8 8H60a8 8 0 0 1-8-8V92Z" fill="#fff" stroke="#E2E8F0" stroke-width="3"/>
        <path d="M40 98 120 34l80 64" stroke="#1E5EFF" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/>
        <rect x="100" y="120" width="40" height="50" rx="4" fill="#0B1F44"/>
        <rect x="68" y="104" width="24" height="22" rx="3" fill="#E8EFFF"/>
        <rect x="148" y="104" width="24" height="22" rx="3" fill="#E8EFFF"/>
        {{-- Wi-Fi barré --}}
        <g transform="translate(170 18)">
            <circle cx="22" cy="22" r="22" fill="#fff" stroke="#E2E8F0" stroke-width="2"/>
            <path d="M10 19a17 17 0 0 1 24 0M14.5 23.5a11 11 0 0 1 15 0M19 28a4.5 4.5 0 0 1 6 0" stroke="#64748B" stroke-width="2.6" stroke-linecap="round"/>
            <circle cx="22" cy="32" r="1.8" fill="#64748B"/>
            <path d="M11 11l22 22" stroke="#DC2626" stroke-width="3" stroke-linecap="round"/>
        </g>
    </svg>

    <h1 class="text-2xl font-bold">Vous êtes hors ligne</h1>
    <p class="mt-2 max-w-sm text-muted">
        Impossible de charger cette page sans connexion. Les annonces que vous avez déjà consultées restent disponibles.
    </p>

    <div class="mt-8 flex flex-col gap-3 sm:flex-row">
        <button type="button" onclick="window.location.reload()"
            class="press inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-primary px-6 font-semibold text-white shadow-sm hover:bg-primary-hover">
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 4v6h6M20 20v-6h-6M5.5 15a7 7 0 0 0 12.3 2.5M18.5 9A7 7 0 0 0 6.2 6.5"/></svg>
            Réessayer
        </button>
        <a href="/" class="press inline-flex h-12 items-center justify-center rounded-xl border border-line bg-white px-6 font-semibold text-navy hover:border-primary hover:text-primary">
            Retour à l'accueil
        </a>
    </div>

    <p class="mt-10 flex items-center gap-2 text-xs text-muted">
        <span class="size-2 animate-pulse rounded-full bg-warning"></span>
        La page se rechargera automatiquement dès le retour de la connexion.
    </p>

    <script>
        window.addEventListener('online', () => window.location.reload());
    </script>
</body>
</html>
