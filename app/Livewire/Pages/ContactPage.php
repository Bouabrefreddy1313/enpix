<?php

namespace App\Livewire\Pages;

use App\Services\Seo\SchemaBuilder;
use App\Services\Seo\SeoService;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** /contact — coordonnées de l'agence (Admin → Paramètres), carte, horaires, schéma LocalBusiness. */
#[Layout('layouts::app-mobile')]
class ContactPage extends Component
{
    public function render(SeoService $seo, SchemaBuilder $schema)
    {
        $data = $seo->page('Contact – agence de location à Abidjan', 'Contactez EnPix : téléphone, WhatsApp, e-mail et adresse de l\'agence. Nous organisons vos visites de logements à Abidjan.', '/contact')
            ->addSchema($schema->organization());

        return view('livewire.pages.contact')->layoutData(['seoData' => $data]);
    }
}
