{{--
    Fil d'Ariane visible (le BreadcrumbList JSON-LD est ajouté par SeoService).
    <x-seo.breadcrumbs :items="$seo->breadcrumbs" />
--}}
@props(['items' => []])

@if (count($items) > 1)
    <nav aria-label="Fil d'Ariane" {{ $attributes->merge(['class' => 'text-sm']) }}>
        <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-muted">
            @foreach ($items as $item)
                <li class="flex items-center gap-1.5">
                    @if (! $loop->last)
                        <a href="{{ $item['url'] }}" wire:navigate class="hover:text-primary hover:underline">{{ $item['name'] }}</a>
                        @icon('chevron-right', 'micro', 'size-3.5 text-slate-300')
                    @else
                        <span class="font-medium text-navy" aria-current="page">{{ $item['name'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
