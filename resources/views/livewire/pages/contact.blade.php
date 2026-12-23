@use('App\Support\Settings')
@php
    $name = Settings::get('agency.name');
    $phone = Settings::get('agency.phone');
    $email = Settings::get('agency.email');
    $whatsapp = Settings::get('agency.whatsapp');
    $address = collect([Settings::get('agency.street'), Settings::get('agency.district'), Settings::get('agency.city')])->filter()->implode(', ');
    $hours = \App\Support\OpeningHours::summary();
    $lat = (float) Settings::get('agency.latitude');
    $lng = (float) Settings::get('agency.longitude');
    $d = 0.005;
@endphp

<div class="mx-auto max-w-5xl px-4 pt-4 lg:px-8 lg:pt-8">
    <x-seo.breadcrumbs :items="[['name' => 'Accueil', 'url' => url('/')], ['name' => 'Contact', 'url' => route('contact')]]" class="mb-2" />
    <h1 class="text-2xl font-bold text-navy lg:text-3xl">Contacter {{ $name }}</h1>
    <p class="mt-2 max-w-2xl text-muted">Une question sur un logement, une visite à organiser, un logement à mettre en location ? Notre équipe vous répond.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-2xl bg-card p-5 shadow-sm ring-1 ring-line/60" aria-labelledby="coords-title">
            <h2 id="coords-title" class="mb-4 font-bold text-navy">Nos coordonnées</h2>
            <address class="space-y-3 text-sm not-italic">
                @if ($phone)
                    <p class="flex items-center gap-3">@icon('phone', 'outline', 'size-5 text-primary')<a href="tel:{{ Settings::phoneE164() }}" class="font-semibold text-navy hover:text-primary">{{ $phone }}</a></p>
                @endif
                @if ($whatsapp)
                    <p class="flex items-center gap-3">@icon('chat-bubble-oval-left', 'outline', 'size-5 text-[#25D366]')<a href="https://wa.me/{{ preg_replace('/\D/', '', (string) $whatsapp) }}" target="_blank" rel="noopener" class="font-semibold text-navy hover:text-primary">WhatsApp</a></p>
                @endif
                @if ($email)
                    <p class="flex items-center gap-3">@icon('envelope', 'outline', 'size-5 text-primary')<a href="mailto:{{ $email }}" class="font-semibold text-navy hover:text-primary">{{ $email }}</a></p>
                @endif
                @if ($address)
                    <p class="flex items-start gap-3">@icon('map-pin', 'outline', 'size-5 shrink-0 text-primary')<span class="text-navy">{{ $address }}, Côte d'Ivoire</span></p>
                @endif
                @if ($hours)
                    <p class="flex items-start gap-3">@icon('clock', 'outline', 'size-5 shrink-0 text-primary')<span class="text-navy">{{ $hours }}</span></p>
                @endif
            </address>
            <p class="mt-5 flex items-start gap-2 rounded-xl bg-primary-light px-4 py-3 text-xs leading-relaxed text-primary">
                @icon('shield-check', 'mini', 'mt-px size-4 shrink-0')
                Ne versez jamais d'argent avant d'avoir visité un logement. {{ $name }} ne demande aucun paiement à distance pour une visite.
            </p>
        </section>

        <section class="overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60" aria-label="Carte">
            @if ($lat && $lng)
                <iframe src="https://www.openstreetmap.org/export/embed.html?bbox={{ $lng - $d }}%2C{{ $lat - $d }}%2C{{ $lng + $d }}%2C{{ $lat + $d }}&layer=mapnik&marker={{ $lat }}%2C{{ $lng }}"
                    title="Carte : agence {{ $name }}" loading="lazy" referrerpolicy="no-referrer" class="block h-80 w-full border-0"></iframe>
                <a href="https://www.google.com/maps/search/?api=1&query={{ $lat }},{{ $lng }}" target="_blank" rel="noopener" class="block px-5 py-3 text-sm font-semibold text-primary hover:underline">Itinéraire vers l'agence</a>
            @else
                <div class="flex h-full min-h-60 items-center justify-center bg-gradient-to-br from-primary-light to-page p-6 text-center text-sm text-muted">
                    Nous intervenons dans toutes les communes d'Abidjan : écrivez-nous pour organiser une visite.
                </div>
            @endif
        </section>
    </div>
</div>
