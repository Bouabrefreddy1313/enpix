{{-- Séparateur "ou" --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-4 text-xs font-semibold tracking-wider text-slate-400 uppercase']) }}>
    <span class="h-px flex-1 bg-line" aria-hidden="true"></span>
    {{ $slot->isEmpty() ? 'ou' : $slot }}
    <span class="h-px flex-1 bg-line" aria-hidden="true"></span>
</div>
