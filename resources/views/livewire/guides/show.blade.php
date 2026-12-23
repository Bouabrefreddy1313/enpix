@php
    $g = $guide;
    $toc = $g->tableOfContents();
    $links = $this->landingLinks();
@endphp

<article class="mx-auto max-w-3xl px-4 pt-4 lg:px-8 lg:pt-8">
    @unless ($g->isPublished())
        <p class="mb-4 rounded-2xl bg-warning-light px-4 py-3 text-sm font-medium text-amber-800">Brouillon — aperçu visible uniquement par l'administrateur (non indexé).</p>
    @endunless

    <x-seo.breadcrumbs :items="$seo->breadcrumbs" class="mb-3" />

    <header>
        <span class="text-xs font-semibold tracking-wide text-primary uppercase">{{ $g->categoryLabel() }}</span>
        <h1 class="mt-1 text-2xl leading-tight font-bold text-navy lg:text-4xl">{{ $g->title }}</h1>
        <p class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted">
            <span>Par {{ $g->author?->name ?? \App\Support\Settings::get('agency.name') }}</span>
            <span aria-hidden="true">·</span>
            <time datetime="{{ $g->updated_at->toDateString() }}">Mis à jour le {{ $g->updated_at->translatedFormat('j F Y') }}</time>
            <span aria-hidden="true">·</span>
            <span>{{ $g->readingMinutes() }} min de lecture</span>
        </p>
        @if ($cover = $g->coverUrl('og'))
            <img src="{{ $cover }}" alt="{{ $g->title }}" width="1200" height="630" fetchpriority="high" class="mt-5 aspect-[1200/630] w-full rounded-2xl object-cover">
        @endif
        @if ($g->excerpt)<p class="mt-5 text-lg leading-relaxed text-navy/85">{{ $g->excerpt }}</p>@endif
    </header>

    @if (count($toc) > 2)
        <nav class="mt-6 rounded-2xl bg-white p-5 ring-1 ring-line/60" aria-labelledby="toc-title">
            <h2 id="toc-title" class="mb-2 text-sm font-bold text-navy">Sommaire</h2>
            <ol class="space-y-1.5 text-sm">
                @foreach ($toc as $item)
                    <li @class(['pl-4' => $item['level'] === 3])><a href="#{{ $item['id'] }}" class="text-muted hover:text-primary">{{ $item['text'] }}</a></li>
                @endforeach
            </ol>
        </nav>
    @endif

    <div class="rich-text mt-8">{!! $g->renderedBody() !!}</div>

    @if ($faq = array_values(array_filter((array) $g->faq, fn ($i) => filled($i['q'] ?? null) && filled($i['a'] ?? null))))
        <section class="mt-10" aria-labelledby="faq-title">
            <h2 id="faq-title" class="mb-3 text-xl font-bold text-navy">Questions fréquentes</h2>
            <div class="divide-y divide-line rounded-2xl bg-white ring-1 ring-line/60">
                @foreach ($faq as $item)
                    <details class="px-5 py-4"><summary class="cursor-pointer font-semibold text-navy">{{ $item['q'] }}</summary><p class="mt-2 text-sm text-muted">{{ $item['a'] }}</p></details>
                @endforeach
            </div>
        </section>
    @endif

    @if ($links)
        <section class="mt-10" aria-labelledby="landing-links-title">
            <h2 id="landing-links-title" class="mb-3 text-lg font-bold text-navy">Voir les logements</h2>
            <ul class="flex flex-wrap gap-2">
                @foreach ($links as $link)
                    <li><a href="{{ $link['url'] }}" wire:navigate class="press inline-flex rounded-full bg-primary-light px-3.5 py-2 text-sm font-semibold text-primary hover:bg-primary hover:text-white">{{ $link['label'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($related->isNotEmpty())
        <section class="mt-10 border-t border-line pt-8" aria-labelledby="related-title">
            <h2 id="related-title" class="mb-3 text-lg font-bold text-navy">À lire aussi</h2>
            <ul class="grid gap-3 sm:grid-cols-3">
                @foreach ($related as $item)
                    <li><a href="{{ $item->url() }}" wire:navigate class="block h-full rounded-2xl bg-white p-4 ring-1 ring-line/60 hover:ring-primary/40">
                        <span class="text-xs font-semibold text-primary">{{ $item->categoryLabel() }}</span>
                        <span class="mt-1 block font-semibold text-navy">{{ $item->title }}</span></a></li>
                @endforeach
            </ul>
        </section>
    @endif
</article>
