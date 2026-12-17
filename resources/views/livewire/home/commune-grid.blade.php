@php $searchUrl = route('properties.index'); @endphp
<div>
    {{-- ============================ PAR COMMUNE ============================ --}}
    @if ($communes->isNotEmpty())
        <section class="mx-auto mt-12 max-w-7xl px-4 lg:mt-16 lg:px-8" aria-labelledby="communes-title">
            <p class="text-xs font-semibold tracking-wider text-primary uppercase">Explorer</p>
            <h2 id="communes-title" class="mb-4 text-xl font-bold text-navy lg:text-2xl">Par commune</h2>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 lg:gap-4">
                @foreach ($communes as $row)
                    @php
                        $palette = ['from-primary to-sky-400', 'from-navy to-primary', 'from-sky-500 to-cyan-400', 'from-indigo-500 to-primary'][$loop->index % 4];
                    @endphp
                    <a href="{{ $searchUrl }}?commune={{ urlencode($row->commune) }}" wire:navigate x-reveal="{{ ($loop->index % 4) * 60 }}"
                        class="press group relative flex h-28 flex-col justify-end overflow-hidden rounded-2xl bg-gradient-to-br {{ $palette }} p-4 text-white shadow-sm transition hover:shadow-lg lg:h-36">
                        @icon('map-pin', 'outline', 'absolute -top-3 -right-3 size-24 text-white/10 transition duration-500 group-hover:scale-110')
                        <span class="relative text-lg leading-tight font-bold">{{ $row->commune }}</span>
                        <span class="relative text-sm text-white/85">{{ $row->total }} {{ $row->total > 1 ? 'biens' : 'bien' }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

</div>
