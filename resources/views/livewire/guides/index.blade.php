@use('App\Enums\GuideCategory')

<div class="mx-auto max-w-5xl px-4 pt-4 lg:px-8 lg:pt-8">
    <x-seo.breadcrumbs :items="[['name' => 'Accueil', 'url' => url('/')], ['name' => 'Guides', 'url' => route('guides.index')]]" class="mb-2" />
    <h1 class="text-2xl font-bold text-navy lg:text-3xl">Guides pour louer à Abidjan</h1>
    <p class="mt-2 max-w-2xl text-muted">Quartiers, conseils aux locataires et démarches : tout ce qu'il faut savoir avant de visiter et de signer.</p>

    <nav class="mt-5 flex flex-wrap gap-2" aria-label="Catégories">
        @foreach (['' => 'Tous', ...GuideCategory::options()] as $value => $label)
            <button type="button" wire:click="$set('category', '{{ $value }}')"
                @class(['press rounded-full px-3.5 py-2 text-sm font-semibold ring-1', 'bg-primary text-white ring-primary' => $category === $value, 'bg-white text-navy ring-line hover:text-primary' => $category !== $value])>{{ $label }}</button>
        @endforeach
    </nav>

    @if ($this->guides->isEmpty())
        <div class="mt-8 rounded-2xl bg-card shadow-sm">
            <x-empty-state icon="book-open" title="Nos guides arrivent bientôt" description="Nous préparons des guides sur les quartiers d'Abidjan et les démarches de location." />
        </div>
    @else
        <ul class="mt-6 grid gap-4 sm:grid-cols-2">
            @foreach ($this->guides as $guide)
                <li wire:key="guide-{{ $guide->id }}">
                    <a href="{{ $guide->url() }}" wire:navigate class="group flex h-full flex-col overflow-hidden rounded-2xl bg-card shadow-sm ring-1 ring-line/60 transition hover:shadow-md">
                        @if ($cover = $guide->coverUrl('card'))
                            <img src="{{ $cover }}" alt="" width="640" height="360" loading="{{ $loop->index < 2 ? 'eager' : 'lazy' }}" class="aspect-video w-full object-cover">
                        @endif
                        <div class="flex flex-1 flex-col p-5">
                            <span class="text-xs font-semibold tracking-wide text-primary uppercase">{{ $guide->categoryLabel() }}</span>
                            <h2 class="mt-1 text-lg leading-snug font-bold text-navy group-hover:text-primary">{{ $guide->title }}</h2>
                            @if ($guide->excerpt)<p class="mt-2 line-clamp-3 text-sm text-muted">{{ $guide->excerpt }}</p>@endif
                            <p class="mt-auto pt-3 text-xs text-muted">{{ $guide->readingMinutes() }} min de lecture · mis à jour le {{ $guide->updated_at->translatedFormat('j F Y') }}</p>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
