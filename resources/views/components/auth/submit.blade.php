{{--
    Bouton principal des formulaires d'authentification (52 px, pleine largeur) avec état de chargement.
    <x-auth.submit target="login" loading="Connexion…">Se connecter</x-auth.submit>
--}}
@props([
    'target',
    'loading' => 'Patientez…',
])

<button type="submit" wire:loading.attr="disabled" wire:target="{{ $target }}"
    {{ $attributes->merge(['class' => 'press relative flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-5 text-[15px] font-bold text-white shadow-lg shadow-primary/25 hover:bg-primary-hover hover:shadow-primary/35 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-80']) }}>
    <span wire:loading.remove wire:target="{{ $target }}" class="flex items-center gap-2">{{ $slot }}</span>
    <span wire:loading.flex wire:target="{{ $target }}" class="items-center gap-2" aria-live="polite">
        <svg class="size-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25" />
            <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
        </svg>
        {{ $loading }}
    </span>
</button>
