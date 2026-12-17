{{--
    Gabarit des pages légales (conditions d'utilisation, confidentialité).
    Variables : $title, $updated (date), $sections (liste de [titre, paragraphes]).
    ⚠️ Textes types à faire relire et compléter (raison sociale, adresse, RCCM) avant la mise en ligne.
--}}
<x-layouts::app-mobile :title="$title">
    <article class="mx-auto max-w-3xl px-4 py-6 lg:px-8 lg:py-10">
        <header class="mb-8 space-y-2">
            <h1 class="text-2xl font-extrabold text-navy lg:text-3xl">{{ $title }}</h1>
            <p class="text-sm text-muted">Dernière mise à jour : {{ $updated }}</p>
        </header>

        <div class="space-y-8">
            @foreach ($sections as [$heading, $paragraphs])
                <section class="space-y-3">
                    <h2 class="text-lg font-bold text-navy">{{ $loop->iteration }}. {{ $heading }}</h2>
                    @foreach ($paragraphs as $paragraph)
                        <p class="leading-relaxed text-slate-600">{{ $paragraph }}</p>
                    @endforeach
                </section>
            @endforeach
        </div>

        <p class="mt-10 rounded-2xl bg-primary-light px-5 py-4 text-sm text-navy">
            Une question ? Écrivez-nous depuis la messagerie de l'application ou appelez le
            <a href="tel:{{ \App\Support\PhoneNumber::e164(config('immo.phone')) }}" class="font-semibold text-primary hover:underline">{{ config('immo.phone') }}</a>.
        </p>
    </article>
</x-layouts::app-mobile>
