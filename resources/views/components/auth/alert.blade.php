{{--
    Alerte en haut des formulaires d'authentification.
    <x-auth.alert :message="$errors->first('form.general')" />            (erreur, rouge doux)
    <x-auth.alert :message="session('status')" type="success" />
--}}
@props([
    'message' => null,
    'type' => 'error',
])

@if (filled($message))
    <div role="{{ $type === 'error' ? 'alert' : 'status' }}"
        {{ $attributes->merge(['class' => 'flex animate-fade-up items-start gap-3 rounded-xl border px-4 py-3 text-sm '.($type === 'error' ? 'border-danger/20 bg-danger-light/60 text-danger' : 'border-success/20 bg-success-light/60 text-success')]) }}>
        @icon($type === 'error' ? 'exclamation-triangle' : 'check-circle', 'outline', 'mt-px size-5 shrink-0')
        <p class="font-medium">{{ $message }}</p>
    </div>
@endif
