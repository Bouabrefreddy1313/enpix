{{--
    Pied de page SEO (pages publiques) : location par commune, par type, liens utiles et coordonnées
    de l'agence (identiques partout : Admin → Paramètres). Rendu serveur, mis en cache 1 h.
--}}
@php
    $agency = [
        'name' => \App\Support\Settings::get('agency.name'),
        'phone' => \App\Support\Settings::get('agency.phone'),
        'email' => \App\Support\Settings::get('agency.email'),
        'address' => collect([\App\Support\Settings::get('agency.street'), \App\Support\Settings::get('agency.district'), \App\Support\Settings::get('agency.city')])->filter()->implode(', '),
    ];
    $footerCommunes = ['cocody', 'yopougon', 'marcory', 'koumassi', 'treichville', 'plateau', 'adjame', 'abobo', 'port-bouet', 'attecoube', 'bingerville', 'anyama', 'songon', 'grand-bassam'];
@endphp

<footer class="mt-16 border-t border-line bg-white" aria-label="Pied de page">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:grid-cols-2 lg:grid-cols-4 lg:px-8">
        <nav aria-labelledby="footer-communes">
            <h2 id="footer-communes" class="mb-3 text-sm font-bold text-navy">Location par commune</h2>
            <ul class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                @foreach ($footerCommunes as $slug)
                    @isset(config('location.communes')[$slug])
                        <li><a href="{{ url('/location/'.$slug) }}" wire:navigate class="text-muted hover:text-primary">Louer à {{ config('location.communes')[$slug] }}</a></li>
                    @endisset
                @endforeach
            </ul>
        </nav>

        <nav aria-labelledby="footer-types">
            <h2 id="footer-types" class="mb-3 text-sm font-bold text-navy">Location par type</h2>
            <ul class="space-y-2 text-sm">
                @foreach (\App\Enums\PropertyType::rentable() as $type)
                    <li><a href="{{ url('/location/'.$type->slug()) }}" wire:navigate class="text-muted hover:text-primary">{{ $type->plural() }} à louer</a></li>
                @endforeach
            </ul>
        </nav>

        <nav aria-labelledby="footer-links">
            <h2 id="footer-links" class="mb-3 text-sm font-bold text-navy">{{ $agency['name'] }}</h2>
            <ul class="space-y-2 text-sm">
                <li><a href="{{ url('/location') }}" wire:navigate class="text-muted hover:text-primary">Toutes les locations</a></li>
                <li><a href="{{ route('guides.index') }}" wire:navigate class="text-muted hover:text-primary">Guides pour bien louer</a></li>
                <li><a href="{{ route('advantages') }}" wire:navigate class="text-muted hover:text-primary">Nos avantages</a></li>
                <li><a href="{{ route('about') }}" wire:navigate class="text-muted hover:text-primary">À propos : nos vérifications</a></li>
                <li><a href="{{ route('contact') }}" wire:navigate class="text-muted hover:text-primary">Contact</a></li>
                <li><a href="{{ auth()->check() ? (\Illuminate\Support\Facades\Route::has('seller.become') ? route('seller.become') : url('/register')) : url('/register') }}" class="font-semibold text-primary hover:underline">Publier mon logement à louer</a></li>
            </ul>
        </nav>

        <div>
            <h2 class="mb-3 text-sm font-bold text-navy">Nous joindre</h2>
            <address class="space-y-2 text-sm text-muted not-italic">
                @if ($agency['address'])<p>{{ $agency['address'] }}, Côte d'Ivoire</p>@endif
                @if ($agency['phone'])<p><a href="tel:{{ \App\Support\Settings::phoneE164() }}" class="hover:text-primary">{{ $agency['phone'] }}</a></p>@endif
                @if ($agency['email'])<p><a href="mailto:{{ $agency['email'] }}" class="hover:text-primary">{{ $agency['email'] }}</a></p>@endif
                @if ($hours = \App\Support\OpeningHours::summary())<p>{{ $hours }}</p>@endif
            </address>
            @if ($social = \App\Support\Settings::socialLinks())
                <ul class="mt-3 flex gap-3 text-sm">
                    @foreach ($social as $href)
                        <li><a href="{{ $href }}" target="_blank" rel="noopener" class="font-semibold text-muted hover:text-primary">{{ str_contains($href, 'wa.me') ? 'WhatsApp' : ucfirst(explode('.', str_replace('www.', '', (string) parse_url($href, PHP_URL_HOST)))[0]) }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
    <a href="{{ route('advantages') }}" wire:navigate class="block border-t border-line bg-primary-light px-4 py-3 text-center text-sm font-semibold text-primary hover:underline">
        Frais d'agence {{ \App\Support\Offre::pourcentageTexte() }} • Visites dès {{ \App\Support\Offre::fcfa(\App\Support\Offre::visitePremiere(), true) }} — sur les logements gérés par EnPix
    </a>
    <div class="border-t border-line">
        <p class="mx-auto flex max-w-7xl flex-wrap gap-x-4 gap-y-1 px-4 py-4 text-xs text-muted lg:px-8">
            <span>© {{ now()->year }} {{ $agency['name'] }} — Location de logements à Abidjan</span>
            <a href="{{ url('/conditions') }}" class="hover:text-primary">Conditions</a>
            <a href="{{ url('/confidentialite') }}" class="hover:text-primary">Confidentialité</a>
        </p>
    </div>
</footer>
