@php $name = \App\Support\Settings::get('agency.name'); @endphp

<article class="mx-auto max-w-3xl px-4 pt-4 lg:px-8 lg:pt-8">
    <x-seo.breadcrumbs :items="[['name' => 'Accueil', 'url' => url('/')], ['name' => 'À propos', 'url' => route('about')]]" class="mb-2" />
    <h1 class="text-2xl font-bold text-navy lg:text-3xl">{{ $name }} : des annonces de location vérifiées à Abidjan</h1>
    <p class="mt-3 text-lg leading-relaxed text-navy/85">
        {{ $name }} aide les locataires à trouver un logement à Abidjan sans multiplier les déplacements : chaque annonce affiche le loyer,
        le coût d'entrée, les compteurs et la disponibilité, avec des photos et souvent une vidéo.
    </p>

    <div class="rich-text mt-8">
        <h2 id="verification">Comment une annonce est validée</h2>
        <ol>
            <li><strong>Dépôt par le propriétaire ou l'agence.</strong> Le logement est décrit en détail : type, pièces, loyer, caution, avance, frais d'agence, compteurs, sécurité, photos.</li>
            <li><strong>Relecture par notre équipe.</strong> Avant toute publication, l'annonce est relue : cohérence du loyer et des conditions d'entrée, qualité et doublons de photos, description, localisation.</li>
            <li><strong>Pas de coordonnées directes.</strong> Les numéros et liens laissés dans les annonces sont masqués : vous passez toujours par {{ $name }}, qui vérifie la disponibilité et organise la visite.</li>
            <li><strong>Corrections ou refus.</strong> Une annonce incomplète est renvoyée au propriétaire pour correction ; une annonce non conforme est refusée.</li>
            <li><strong>Suivi après publication.</strong> Toute modification d'une annonce en ligne est revalidée. Un logement loué est signalé « loué », puis retiré du site.</li>
        </ol>

        <h2 id="cout-entree">Le coût d'entrée affiché</h2>
        <p>Pour entrer dans un logement, il faut souvent prévoir plusieurs mois de loyer (caution, avance) et des frais d'agence. Nous calculons ce total à partir des informations données par le propriétaire et l'affichons sur chaque annonce, avec le détail. Il est à confirmer lors de la visite.</p>

        <h2 id="conseils">Nos conseils</h2>
        <ul>
            <li>Ne versez jamais d'argent avant d'avoir visité le logement.</li>
            <li>Vérifiez les compteurs (électricité, eau) et l'état des pièces pendant la visite.</li>
            <li>Demandez un reçu pour chaque somme versée et un contrat de bail écrit.</li>
        </ul>
        <p>Consultez aussi nos <a href="{{ route('guides.index') }}">guides pour bien louer</a> ou <a href="{{ route('contact') }}">contactez-nous</a>.</p>
    </div>
</article>
