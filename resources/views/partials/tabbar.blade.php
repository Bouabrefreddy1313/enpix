{{--
    Barre d'onglets mobile (client, vendeur ou admin selon App\Support\Navigation).
    Variables : $tabs, $isActive (closure), $tabLink (closure : attributs du lien), $badgeText (closure).
    Onglet "fab" : bouton central bleu surélevé (vendeur → Publier un bien).
    Masquée sur les écrans immersifs (fiche, chat) et sur desktop.
--}}
<nav class="safe-bottom fixed inset-x-0 bottom-0 z-50 border-t border-line bg-white/90 backdrop-blur-lg group-data-[immersive]/body:hidden lg:hidden"
    aria-label="Navigation">
    <ul class="mx-auto grid h-16 max-w-md grid-cols-5">
        @foreach ($tabs as $tab)
            <li class="relative">
                @if (! empty($tab['fab']))
                    <a href="{{ $tab['href'] }}" wire:navigate data-nav-match="{{ $tab['match'] }}" data-active="{{ $isActive($tab) ? 'true' : 'false' }}"
                        class="group/link flex h-full flex-col items-center justify-end gap-1 pb-1.5 text-[11px] font-semibold text-slate-400 data-[active=true]:text-primary"
                        aria-label="{{ $tab['label'] }} un bien">
                        <span class="press absolute -top-5 left-1/2 flex size-14 -translate-x-1/2 items-center justify-center rounded-full bg-primary text-white shadow-lg ring-4 shadow-primary/40 ring-white transition hover:bg-primary-hover group-data-[active=true]/link:rotate-45">
                            @icon($tab['icon'], 'outline', 'size-7')
                        </span>
                        <span>{{ $tab['label'] }}</span>
                    </a>
                @else
                    <a href="{{ $tab['href'] }}" {{ $tabLink($tab) }} data-nav-match="{{ $tab['match'] }}" data-active="{{ $isActive($tab) ? 'true' : 'false' }}"
                        @if ($isActive($tab)) aria-current="page" @endif
                        class="press group/link flex h-full flex-col items-center justify-center gap-1 text-[11px] font-semibold text-slate-400 transition-colors hover:text-navy data-[active=true]:text-primary">
                        <span class="animate-indicator-in absolute top-0 left-1/2 -ml-4 hidden h-1 w-8 rounded-b-full bg-primary group-data-[active=true]/link:block" aria-hidden="true"></span>

                        <span class="relative">
                            @icon($tab['icon'], 'outline', 'size-6 group-data-[active=true]/link:hidden')
                            @icon($tab['icon'], 'solid', 'size-6 hidden group-data-[active=true]/link:block')
                            @if (array_key_exists('badge', $tab))
                                <span x-data="{ n: {{ (int) $tab['badge'] }} }" x-on:unread-count.window="n = $event.detail.count" x-show="n > 0" x-text="n > 99 ? '99+' : n" @if (! $tab['badge']) style="display: none" @endif
                                    class="absolute -top-1.5 -right-2.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-danger px-1 text-[10px] leading-[18px] font-bold text-white ring-2 ring-white">{{ $badgeText((int) $tab['badge']) }}</span>
                            @endif
                        </span>
                        <span class="max-w-full truncate px-0.5">{{ $tab['label'] }}</span>
                    </a>
                @endif
            </li>
        @endforeach
    </ul>
</nav>
