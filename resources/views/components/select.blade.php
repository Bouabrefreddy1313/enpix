{{--
    <x-select label="Commune" wire:model="form.commune" :options="$communes" placeholder="Choisir…" />
    :options accepte [valeur => libellé] ou une liste simple ['Cocody', 'Marcory'].
--}}
@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'options' => [],
    'placeholder' => null,
    'hint' => null,
])

@php
    $model = $attributes->wire('model')->value();
    $key = $name ?? $model;
    $id = $id ?? 'select-'.($key ? \Illuminate\Support\Str::slug($key) : \Illuminate\Support\Str::random(6));
    $error = $key ? $errors->first($key) : null;
    $isList = array_is_list($options);
@endphp

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-navy">{{ $label }}</label>
    @endif

    <select
        id="{{ $id }}"
        @if ($name) name="{{ $name }}" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->merge(['class' => 'form-select block h-12 w-full rounded-xl border bg-white pr-10 pl-4 text-base text-navy transition focus:border-primary focus:ring-4 focus:ring-primary/15 sm:text-sm '.($error ? 'border-danger' : 'border-line')]) }}
    >
        @if ($placeholder)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $value => $optionLabel)
            <option value="{{ $isList ? $optionLabel : $value }}">{{ $optionLabel }}</option>
        @endforeach
        {{ $slot }}
    </select>

    @if ($error)
        <p id="{{ $id }}-error" class="text-sm text-danger">{{ $error }}</p>
    @elseif ($hint)
        <p class="text-sm text-muted">{{ $hint }}</p>
    @endif
</div>
