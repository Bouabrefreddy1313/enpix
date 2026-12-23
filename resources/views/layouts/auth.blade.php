{{--
    Layout des pages d'authentification (connexion, inscription, mot de passe, vérification e-mail).
      - Livewire / Volt : #[Layout('layouts::auth')] + #[Title('Connexion')]

    Mobile (< lg) : photo en haut (35 % de l'écran) + carte blanche en "bottom sheet" qui remonte dessus.
    Desktop (≥ lg) : écran coupé en deux — photo et arguments à gauche, formulaire centré à droite.
    Pas de barre d'onglets ni d'en-tête de l'application.

    Photo : public/images/auth-banner.webp (+ auth-banner-mobile.webp facultatif, ≤ 200 Ko).
    Sans photo, un dégradé bleu prend le relais.
--}}
@props([
    'title' => null,
])

@php
    $banner = is_file(public_path('images/auth-banner.webp')) ? '/images/auth-banner.webp' : null;
    $bannerMobile = is_file(public_path('images/auth-banner-mobile.webp')) ? '/images/auth-banner-mobile.webp' : null;

    $arguments = [
        ['icon' => 'tag', 'title' => 'Frais d\'agence à '.\App\Support\Offre::pourcentageTexte(), 'text' => 'Au lieu d\''.\App\Support\Offre::moisMarcheTexte().' de loyer en général, sur les logements gérés par EnPix.'],
        ['icon' => 'check-badge', 'title' => 'Annonces vérifiées', 'text' => 'Chaque annonce est relue et validée par notre équipe.'],
        ['icon' => 'chat-bubble-left-right', 'title' => 'Discutez directement avec nous', 'text' => 'Posez vos questions et recevez photos et vidéos.'],
        ['icon' => 'calendar-days', 'title' => 'Visites dès '.\App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere(), true), 'text' => 'Puis '.\App\Support\Offre::fcfa(\App\Support\Offre::visiteSuivante(), true).' par logement suivant, sur rendez-vous.'],
    ];
@endphp

<!DOCTYPE html>
<html lang="fr-CI" class="bg-navy lg:bg-white">
<head>
    @include('partials.app-head', ['title' => $title])
    @if ($banner)
        <link rel="preload" as="image" href="{{ $bannerMobile ?? $banner }}" @if ($bannerMobile) media="(max-width: 1023px)" @endif fetchpriority="high">
    @endif
</head>
<body class="min-h-[100dvh] overflow-x-hidden bg-white font-sans text-navy antialiased">
    @include('partials.app-loader')

    <div class="flex min-h-[100dvh] flex-col lg:grid lg:grid-cols-2">

        {{-- ============================ VISUEL ============================ --}}
        {{-- @persist : la photo ne se recharge pas lors du passage connexion ↔ inscription --}}
        @persist('auth-visual')
        <aside class="relative h-[35dvh] min-h-60 shrink-0 overflow-hidden bg-navy lg:sticky lg:top-0 lg:h-[100dvh]">
            @if ($banner)
                <picture>
                    @if ($bannerMobile)
                        <source media="(max-width: 1023px)" srcset="{{ $bannerMobile }}" type="image/webp">
                    @endif
                    <img src="{{ $banner }}" alt="Famille souriante devant sa nouvelle maison" width="1600" height="1200"
                        fetchpriority="high" decoding="async" class="absolute inset-0 size-full object-cover object-center">
                </picture>
            @else
                {{-- Sans photo : dégradé de la marque avec silhouettes de maisons --}}
                <div class="absolute inset-0 bg-gradient-to-br from-primary via-[#1648C9] to-navy" aria-hidden="true">
                    <svg class="absolute -right-10 bottom-0 h-3/4 w-auto text-white/10 lg:right-0 lg:h-1/2" viewBox="0 0 400 300" fill="currentColor">
                        <path d="M40 300V170l90-70 90 70v130h-60v-70h-60v70Z" />
                        <path d="M210 300V130L300 60l90 70v170h-50v-60h-60v60Z" opacity=".6" />
                    </svg>
                </div>
            @endif

            {{-- Dégradé navy → transparent pour la lisibilité du texte --}}
            <div class="absolute inset-0 bg-gradient-to-t from-navy via-navy/55 to-navy/20 lg:bg-gradient-to-tr lg:from-navy/95 lg:via-navy/60 lg:to-navy/10" aria-hidden="true"></div>

            <div class="relative flex h-full flex-col px-5 pt-[calc(env(safe-area-inset-top)+1rem)] pb-12 lg:p-12 xl:p-16">
                <div class="flex items-center gap-3">
                    {{-- Retour à la page précédente (mobile) --}}
                    <button type="button" x-data x-on:click="window.immoBack ? window.immoBack(@js(route('home'))) : history.back()"
                        class="press flex size-10 shrink-0 items-center justify-center rounded-full bg-white/15 text-white ring-1 ring-white/20 backdrop-blur-md hover:bg-white/25 focus-visible:outline-2 focus-visible:outline-white lg:hidden"
                        aria-label="Retour à la page précédente">
                        @icon('arrow-left', 'outline', 'size-5')
                    </button>
                    <x-auth.brand />
                </div>

                <div class="mt-auto max-w-lg">
                    <p class="text-[22px] leading-tight font-extrabold text-white text-balance sm:text-3xl lg:text-[2.6rem] lg:leading-[1.1]">
                        Trouvez votre futur chez-vous à Abidjan
                    </p>
                    <p class="mt-3 text-sm text-white/80 lg:text-base">
                        Frais d'agence {{ \App\Support\Offre::pourcentageTexte() }} • Visites dès {{ \App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere(), true) }}
                        <span class="hidden lg:inline">— sur les logements gérés par EnPix.</span>
                    </p>

                    <ul class="mt-10 hidden space-y-5 lg:block">
                        @foreach ($arguments as $argument)
                            <li class="flex items-start gap-4">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-white/12 text-white ring-1 ring-white/20 backdrop-blur-md">
                                    @icon($argument['icon'], 'outline', 'size-6')
                                </span>
                                <span>
                                    <span class="block font-bold text-white">{{ $argument['title'] }}</span>
                                    <span class="block text-sm text-white/70">{{ $argument['text'] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </aside>
        @endpersist

        {{-- ============================ FORMULAIRE ============================ --}}
        {{-- Mobile : carte "bottom sheet" qui remonte sur la photo. Le champ actif reste visible au-dessus du clavier. --}}
        <main
            x-data
            x-on:focusin="window.innerWidth < 1024 && $event.target.matches('input, select, textarea') && setTimeout(() => $event.target.scrollIntoView({ block: 'center', behavior: 'smooth' }), 300)"
            class="relative z-10 -mt-8 flex flex-1 flex-col rounded-t-[32px] bg-white shadow-[0_-12px_32px_-12px_rgb(11_31_68/0.25)] lg:mt-0 lg:items-center lg:justify-center lg:rounded-none lg:shadow-none"
        >
            {{-- Poignée --}}
            <div class="flex justify-center pt-3 lg:hidden" aria-hidden="true">
                <span class="h-1.5 w-11 rounded-full bg-slate-200"></span>
            </div>

            <div class="mx-auto w-full max-w-md animate-fade-up px-5 pt-5 pb-[calc(env(safe-area-inset-bottom)+2rem)] sm:px-8 lg:py-12">
                {{ $slot }}
            </div>
        </main>
    </div>

    <x-toast />
    @livewireScripts
</body>
</html>
