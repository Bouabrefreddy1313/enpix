<?php

namespace Tests\Feature;

use App\Enums\PropertyStatus;
use App\Livewire\Admin\Seo\PageEditor;
use App\Livewire\Admin\Seo\Redirects;
use App\Livewire\Admin\Settings;
use App\Models\Guide;
use App\Models\Property;
use App\Models\Redirect;
use App\Models\User;
use Database\Seeders\GuideSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * SEO : balises meta, canonical, noindex des zones privées, robots.txt, sitemaps,
 * redirections 301 des anciennes URL (vente, /annonces), guides, outils d'administration.
 */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole(User::ROLE_ADMIN);
    }

    /* ----------------------------- Balises ----------------------------- */

    public function test_home_has_complete_meta_tags_and_schemas(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<html lang="fr-CI"', $html);
        $this->assertMatchesRegularExpression('#<title>[^<]{10,60}</title>#u', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/').'">', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="fr_CI"', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image"', $html);
        $this->assertStringContainsString('"RealEstateAgent"', $html);
        $this->assertStringContainsString('"@type":"WebSite"', $html);
        $this->assertStringContainsString('"@type":"SearchAction"', $html);

        preg_match('#<meta name="description" content="([^"]*)"#', $html, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->assertLessThanOrEqual(155, mb_strlen(html_entity_decode($m[1])));

        // Une seule balise H1
        $this->assertSame(1, preg_match_all('#<h1[\s>]#', $html));
    }

    public function test_private_pages_are_never_indexed(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex', false);
        $this->get('/register')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/admin')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/favoris')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // Recherche interne avec texte libre : noindex
        $this->get('/location?q=piscine')->assertSee('<meta name="robots" content="noindex, follow"', false);
    }

    public function test_robots_txt_and_sitemaps(): void
    {
        app()->detectEnvironment(fn () => 'production');
        $published = Property::factory()->create(['commune' => 'Cocody', 'type' => 'studio']);
        $draft = Property::factory()->draft()->create();
        Property::factory()->count(2)->create(['commune' => 'Cocody', 'type' => 'studio']);

        $this->get('/robots.txt')->assertOk()
            ->assertSee('Disallow: /admin')
            ->assertSee('Disallow: /vendeur')
            ->assertSee('Disallow: /messages')
            ->assertSee('Sitemap: '.route('sitemap'));

        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('sitemap.show', 'annonces'))
            ->assertSee(route('sitemap.show', 'pages-location'));

        $listings = $this->get('/sitemaps/annonces.xml')->assertOk()->getContent();
        $this->assertStringContainsString(e($published->url()), $listings);
        $this->assertStringNotContainsString(e($draft->url()), $listings);
        $this->assertNotFalse(simplexml_load_string($listings));

        // Page de location avec ≥ 3 annonces : dans le sitemap ; page vide : absente
        $landings = $this->get('/sitemaps/pages-location.xml')->assertOk()->getContent();
        $this->assertStringContainsString(url('/location/cocody/studio').'<', $landings);
        $this->assertStringNotContainsString(url('/location/yopougon/villa').'<', $landings);
    }

    public function test_robots_txt_blocks_everything_outside_production(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
    }

    /* ----------------------- Anciennes adresses (301) ----------------------- */

    public function test_old_sale_and_listing_urls_are_permanently_redirected(): void
    {
        $this->get('/annonces')->assertStatus(301)->assertRedirect(url('/location'));
        $this->get('/annonces?type=appartement&commune=Cocody&transaction=vente')->assertStatus(301)->assertRedirect(url('/location/cocody/appartement'));
        $this->get('/annonces?type=maison&commune=Riviera')->assertStatus(301)->assertRedirect(url('/location/cocody/maison-basse'));
        $this->get('/vente/villa')->assertStatus(301)->assertRedirect(url('/location/villa'));
        $this->get('/acheter')->assertStatus(301)->assertRedirect(url('/location'));
        $this->get('/location?transaction=vente')->assertStatus(301);
        $this->get('/Location/Cocody')->assertStatus(301)->assertRedirect(url('/location/cocody'));

        $property = Property::factory()->create();
        $this->get('/annonces/'.$property->slug)->assertStatus(301)->assertRedirect($property->url());
        $this->get('/annonces/slug-disparu')->assertStatus(301)->assertRedirect(url('/location'));
    }

    public function test_admin_redirects_are_applied_with_301_or_410(): void
    {
        Livewire::actingAs($this->admin())->test(Redirects::class)
            ->set('from', '/Ancienne-Page/')
            ->set('to', '/location/cocody')
            ->call('save')
            ->assertHasNoErrors();

        $this->get('/ancienne-page')->assertStatus(301)->assertRedirect(url('/location/cocody'));
        $this->assertSame(1, Redirect::query()->where('from_path', '/ancienne-page')->value('hits'));

        Livewire::actingAs($this->admin())->test(Redirects::class)
            ->set('from', '/page-supprimee')->set('code', 410)->call('save')->assertHasNoErrors();
        $this->get('/page-supprimee')->assertStatus(410);
    }

    /* ----------------------------- Guides ----------------------------- */

    public function test_draft_guides_are_seeded_unpublished_and_hidden(): void
    {
        $this->seed(GuideSeeder::class);
        $this->seed(GuideSeeder::class); // idempotent

        $this->assertSame(6, Guide::query()->count());
        $this->assertSame(0, Guide::query()->published()->count());
        $this->assertTrue(Guide::query()->get()->every(fn (Guide $g) => str_contains($g->body, '[À VÉRIFIER')));

        $guide = Guide::query()->first();
        $this->get($guide->url())->assertNotFound();
        $this->actingAs($this->admin())->get($guide->url())->assertOk()->assertSee('Brouillon');
    }

    public function test_published_guide_has_toc_article_schema_and_landing_links(): void
    {
        $guide = Guide::query()->create([
            'title' => 'Bien choisir son quartier à Cocody',
            'category' => 'quartiers',
            'status' => 'publie',
            'body' => "Intro.\n\n## Riviera\n\nTexte.\n\n## Angré\n\nTexte.\n\n## Deux-Plateaux\n\nTexte.",
            'related_paths' => ['/location/cocody'],
        ]);

        $this->get('/guide/'.$guide->slug)->assertOk()
            ->assertSee('Sommaire')
            ->assertSee('id="riviera"', false)
            ->assertSee('"@type":"Article"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('href="'.url('/location/cocody').'"', false);

        $this->get('/guides')->assertOk()->assertSee('Bien choisir son quartier à Cocody');
    }

    /* ------------------------- Administration SEO ------------------------- */

    public function test_admin_can_write_a_landing_page_text_and_force_indexing(): void
    {
        Livewire::actingAs($this->admin())->withQueryParams(['path' => '/location/yopougon/studio'])->test(PageEditor::class)
            ->set('h1', 'Studios à louer à Yopougon : notre sélection')
            ->set('intro', 'Une introduction rédigée par l\'équipe.')
            ->set('index', '1')
            ->call('save')
            ->assertHasNoErrors();

        $this->get('/location/yopougon/studio')->assertOk()
            ->assertSee('Studios à louer à Yopougon : notre sélection')
            ->assertSee('Une introduction rédigée par l\'équipe.')
            ->assertSee('<meta name="robots" content="index, follow', false);
    }

    public function test_admin_settings_update_agency_details_everywhere(): void
    {
        Livewire::actingAs($this->admin())->test(Settings::class)
            ->set('values.agency__phone', '+225 27 22 11 22 33')
            ->set('values.agency__hours', 'Lundi au samedi')
            ->call('save')
            ->assertHasNoErrors(); // (voir les erreurs éventuelles ci-dessus)

        $this->get('/contact')->assertOk()->assertSee('+225 27 22 11 22 33')->assertSee('Lundi au samedi')->assertSee('"RealEstateAgent"', false);
        $this->get('/')->assertSee('+225 27 22 11 22 33'); // pied de page
    }

    public function test_seo_checklist_and_snippet_are_shown_in_the_editor(): void
    {
        $property = Property::factory()->create(['type' => 'appartement', 'rooms' => 3, 'commune' => 'Cocody', 'quartier' => 'Angré', 'price' => 250000]);

        Livewire::actingAs($this->admin())->test(\App\Livewire\Admin\Properties\Editor::class, ['property' => $property])
            ->call('goToStep', 5)
            ->assertSee('Qualité de l\'annonce', false)
            ->assertSee('Aperçu Google')
            ->assertSee('Appartement 3 pièces à louer Cocody');
    }

    public function test_property_status_archive_hides_listing(): void
    {
        $archived = Property::factory()->archived()->create();
        $this->assertSame(PropertyStatus::Archive, $archived->status);
        $this->assertFalse(Property::query()->published()->whereKey($archived->id)->exists());
    }
}
