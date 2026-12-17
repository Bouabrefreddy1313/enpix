{{--
    <x-textarea label="Description" wire:model="form.description" rows="8" :maxlength="10000" />
    Avec :maxlength, un compteur de caractères s'affiche.
--}}
@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'hint' => null,
    'maxlength' => null,
])

@php
    $model = $attributes->wire('model')->value();
    $key = $name ?? $model;
    $id = $id ?? 'textarea-'.($key ? \Illuminate\Support\Str::slug($key) : \Illuminate\Support\Str::random(6));
    $error = $key ? $errors->first($key) : null;
@endphp

<div class="space-y-1.5" @if ($maxlength) x-data="{ count: 0 }" x-init="$nextTick(() => count = $refs.field.value.length)" @endif>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-navy">{{ $label }}</label>
    @endif

    <textarea
        id="{{ $id }}"
        @if ($name) name="{{ $name }}" @endif
        @if ($maxlength) maxlength="{{ $maxlength }}" x-ref="field" x-on:input="count = $event.target.value.length" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->merge(['rows' => 5, 'class' => 'form-textarea block w-full rounded-xl border bg-white px-4 py-3 text-base leading-relaxed text-navy placeholder:text-slate-400 transition focus:border-primary focus:ring-4 focus:ring-primary/15 '.($error ? 'border-danger' : 'border-line')]) }}
    ></textarea>

    <div class="flex items-start justify-between gap-4">
        @if ($error)
            <p id="{{ $id }}-error" class="text-sm text-danger">{{ $error }}</p>
        @elseif ($hint)
            <p class="text-sm text-muted">{{ $hint }}</p>
        @else
            <span></span>
        @endif

        @if ($maxlength)
            <p class="shrink-0 text-xs text-muted tabular-nums"><span x-text="count"></span> / {{ number_format($maxlength, 0, ',', ' ') }}</p>
        @endif
    </div>
</div>
