<div>
    {{-- ============================ À LA UNE ============================ --}}
    @if ($properties->isNotEmpty())
        <section class="mt-10 lg:mt-14" x-data="carousel" wire:ignore aria-labelledby="featured-title">
            <div class="mx-auto flex max-w-7xl items-end justify-between gap-4 px-4 lg:px-8">
                <div>
                    <p class="text-xs font-semibold tracking-wider text-primary uppercase">Sélection</p>
                    <h2 id="featured-title" class="text-xl font-bold text-navy lg:text-2xl">À la une</h2>
                </div>
                <div class="hidden gap-2 sm:flex">
                    <button type="button" x-ref="prev" class="press flex size-10 items-center justify-center rounded-full bg-white text-navy shadow-sm ring-1 ring-line hover:text-primary" aria-label="Précédent">
                        @icon('chevron-left', 'outline', 'size-5')
                    </button>
                    <button type="button" x-ref="next" class="press flex size-10 items-center justify-center rounded-full bg-white text-navy shadow-sm ring-1 ring-line hover:text-primary" aria-label="Suivant">
                        @icon('chevron-right', 'outline', 'size-5')
                    </button>
                </div>
            </div>

            <div class="mx-auto max-w-7xl lg:px-8">
                <div x-ref="swiper" class="swiper px-4! pt-4! pb-10! lg:px-1!">
                    <div class="swiper-wrapper">
                        @foreach ($properties as $property)
                            <div class="swiper-slide h-auto!" wire:key="featured-{{ $property->id }}">
                                <x-property-card :property="$property" :gallery="false" :eager="$loop->index < 2"
                                    :favorited="in_array($property->id, $this->favoriteIds)" class="h-full" />
                            </div>
                        @endforeach
                    </div>
                    <div x-ref="pagination" class="swiper-pagination"></div>
                </div>
            </div>
        </section>
    @endif

</div>
