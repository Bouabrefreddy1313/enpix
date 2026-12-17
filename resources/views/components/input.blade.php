{{--
    <x-input label="Téléphone" type="tel" wire:model="phone" icon="phone" placeholder="07 00 00 00 00" />
    <x-input label="Mot de passe" type="password" wire:model="password" />   (bouton afficher/masquer)
    L'erreur de validation est lue automatiquement depuis $errors (clé = name ou wire:model).
--}}
@props([
    'label' => null,
    'name' => null,
    'type' => 'text',
    'id' => null,
    'icon' => null,
    'hint' => null,
])

@php
    $model = $attributes->wire('model')->value();
    $key = $name ?? $model;
    $id = $id ?? 'input-'.($key ? \Illuminate\Support\Str::slug($key) : \Illuminate\Support\Str::random(6));
    $error = $key ? $errors->first($key) : null;
    $isPassword = $type === 'password';

    $inputClasses = implode(' ', [
        'form-input block w-full h-12 rounded-xl border bg-white text-base text-navy placeholder:text-slate-400',
        'transition focus:border-primary focus:ring-4 focus:ring-primary/15 disabled:bg-slate-50 disabled:text-muted',
        $error ? 'border-danger focus:border-danger focus:ring-danger/15' : 'border-line',
        $icon ? 'pl-11' : 'pl-4',
        $isPassword ? 'pr-12' : 'pr-4',
    ]);
@endphp

<div class="space-y-1.5" @if ($isPassword) x-data="{ reveal: false }" @endif>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-navy">{{ $label }}</label>
    @endif

    <div class="relative">
        @if ($icon)
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                @icon($icon, 'outline', 'size-5')
            </span>
        @endif

        <input
            id="{{ $id }}"
            @if ($name) name="{{ $name }}" @endif
            @if ($isPassword) :type="reveal ? 'text' : 'password'" type="password" @else type="{{ $type }}" @endif
            @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            {{ $attributes->merge(['class' => $inputClasses]) }}
        >

        @if ($isPassword)
            <button type="button" x-on:click="reveal = !reveal"
                class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-slate-400 hover:text-primary"
                :aria-label="reveal ? 'Masquer le mot de passe' : 'Afficher le mot de passe'">
                <span x-show="!reveal">@icon('eye', 'outline', 'size-5')</span>
                <span x-show="reveal" x-cloak>@icon('eye-slash', 'outline', 'size-5')</span>
            </button>
        @endif
    </div>

    @if ($error)
        <p id="{{ $id }}-error" class="text-sm text-danger">{{ $error }}</p>
    @elseif ($hint)
        <p class="text-sm text-muted">{{ $hint }}</p>
    @endif
</div>
