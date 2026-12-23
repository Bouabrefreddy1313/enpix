{{--
    Données structurées JSON-LD (objets construits par App\Services\Seo\SchemaBuilder, jamais à la main).
    JSON_HEX_TAG : empêche toute fermeture prématurée de la balise <script>.
--}}
@props(['schemas' => []])

@foreach (array_filter($schemas) as $schema)
    <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endforeach
