<?php

namespace App\Livewire\Pages;

use App\Services\Seo\SeoService;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** /a-propos — qui nous sommes, comment les annonces sont vérifiées et validées (page de confiance). */
#[Layout('layouts::app-mobile')]
class AboutPage extends Component
{
    public function render(SeoService $seo)
    {
        $data = $seo->page('À propos : des annonces de location vérifiées', 'Comment EnPix vérifie chaque annonce de location à Abidjan avant publication : relecture, photos, conditions d\'entrée, annonces louées retirées.', '/a-propos');

        return view('livewire.pages.about')->layoutData(['seoData' => $data]);
    }
}
