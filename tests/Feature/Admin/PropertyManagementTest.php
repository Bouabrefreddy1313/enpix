<?php

namespace Tests\Feature\Admin;

use App\Enums\PropertyStatus;
use App\Livewire\Admin\Properties\Editor;
use App\Livewire\Admin\Properties\Index;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PropertyManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['media-library.queue_conversions_by_default' => false]);

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole(User::ROLE_ADMIN);
    }

    /* ---------------------------- Accès ---------------------------- */

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.properties.index'))->assertRedirect(route('login'));
    }

    public function test_clients_cannot_access_admin(): void
    {
        $client = User::factory()->create()->assignRole(User::ROLE_CLIENT);

        $this->actingAs($client)->get(route('admin.properties.index'))->assertForbidden();
        $this->actingAs($client)->get(route('admin.properties.create'))->assertForbidden();
    }

    public function test_admin_sees_the_list_and_the_forms(): void
    {
        $property = Property::factory()->create(['title' => 'Villa témoin à Cocody']);

        $this->actingAs($this->admin)->get(route('admin.properties.index'))
            ->assertOk()
            ->assertSee('Villa témoin à Cocody')
            ->assertSee($property->reference);

        $this->actingAs($this->admin)->get(route('admin.properties.create'))->assertOk()->assertSee('Infos générales');
        $this->actingAs($this->admin)->get(route('admin.properties.edit', $property))->assertOk()->assertSee($property->reference);
    }

    /* ---------------------------- Liste ---------------------------- */

    public function test_list_can_be_searched_and_filtered(): void
    {
        Property::factory()->create(['title' => 'Studio Yopougon', 'commune' => 'Yopougon', 'status' => PropertyStatus::Publie]);
        Property::factory()->draft()->create(['title' => 'Duplex Marcory', 'commune' => 'Marcory']);

        Livewire::actingAs($this->admin)->test(Index::class)
            ->set('search', 'Studio')
            ->assertSee('Studio Yopougon')
            ->assertDontSee('Duplex Marcory')
            ->set('search', '')
            ->set('status', 'brouillon')
            ->assertSee('Duplex Marcory')
            ->assertDontSee('Studio Yopougon');
    }

    public function test_status_can_be_changed_and_property_featured(): void
    {
        $property = Property::factory()->draft()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('changeStatus', $property->id, 'publie')
            ->assertDispatched('toast')
            ->call('toggleFeatured', $property->id);

        $property->refresh();
        $this->assertSame(PropertyStatus::Publie, $property->status);
        $this->assertNotNull($property->published_at);
        $this->assertTrue($property->is_featured);
    }

    public function test_property_can_be_soft_deleted_and_restored(): void
    {
        $property = Property::factory()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('confirmDelete', $property->id)
            ->assertDispatched('open-modal')
            ->call('delete');

        $this->assertSoftDeleted($property);

        Livewire::actingAs($this->admin)->test(Index::class)->call('restore', $property->id);
        $this->assertNotSoftDeleted($property);
    }

    public function test_property_can_be_duplicated_as_draft(): void
    {
        $property = Property::factory()->create(['title' => 'Appartement original']);
        $property->addMedia(UploadedFile::fake()->image('a.jpg', 800, 600))->toMediaCollection('cover');

        Livewire::actingAs($this->admin)->test(Index::class)->call('duplicate', $property->id);

        $copy = Property::query()->latest('id')->first();
        $this->assertNotSame($property->id, $copy->id);
        $this->assertSame('Appartement original (copie)', $copy->title);
        $this->assertSame(PropertyStatus::Brouillon, $copy->status);
        $this->assertNotSame($property->url(), $copy->url()); // même slug possible : la référence rend l'adresse unique
        $this->assertNotSame($property->reference, $copy->reference);
        $this->assertCount(1, $copy->getMedia('cover'));
    }

    /* --------------------------- Formulaire -------------------------- */

    public function test_step_validation_blocks_navigation(): void
    {
        Livewire::actingAs($this->admin)->test(Editor::class)
            ->call('next')
            ->assertHasErrors(['form.title', 'form.type', 'form.price'])
            ->assertSet('step', 1);
    }

    public function test_admin_can_create_and_publish_a_property_with_photos(): void
    {
        $component = Livewire::actingAs($this->admin)->test(Editor::class)
            ->set('form.title', 'Villa 4 pièces à Bingerville')
            ->set('form.type', 'villa')
            ->set('form.rooms', 4)
            ->set('form.price', '400 000')
            ->set('form.deposit_months', 2)
            ->set('form.advance_months', 2)
            ->call('next')->assertHasNoErrors()->assertSet('step', 2)
            ->set('form.commune', 'Bingerville')
            ->set('form.quartier', 'Cité Eloka')
            ->call('next')->assertHasNoErrors()
            ->set('form.bedrooms', 3)
            ->set('form.bathrooms', 2)
            ->set('form.features', ['parking', 'forage'])
            ->call('next')->assertHasNoErrors()
            ->set('upload', UploadedFile::fake()->image('salon.jpg', 1200, 900))
            ->set('upload', UploadedFile::fake()->image('facade.png', 1200, 900));

        $second = $component->get('imageOrder')[1];

        $component
            ->call('setCover', $second)
            ->call('next')->assertHasNoErrors()->assertSet('step', 5)
            ->set('form.description', 'Belle villa neuve dans une cité sécurisée avec jardin et forage.')
            ->call('save', 'publish')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.properties.index'));

        $property = Property::query()->firstOrFail();
        $this->assertSame(400000, $property->price);
        $this->assertSame(PropertyStatus::Publie, $property->status);
        $this->assertSame('IMM-0001', $property->reference);
        $this->assertSame('villa-4-pieces-bingerville-cite-eloka', $property->slug);
        $this->assertSame(1600000, $property->entry_cost);       // 2 mois de caution + 2 mois d'avance
        $this->assertStringEndsWith('/annonce/villa-4-pieces-bingerville-cite-eloka-imm-0001', $property->url());
        $this->assertSame(['parking', 'forage'], $property->features);

        $cover = $property->getFirstMedia('cover');
        $this->assertNotNull($cover);
        $this->assertSame('facade', $cover->name);               // la couverture choisie
        $this->assertSame('image/webp', $cover->mime_type);      // compressée en WebP
        $this->assertCount(1, $property->getMedia('images'));
    }

    public function test_admin_video_is_saved_and_playable_on_the_property_page(): void
    {
        // En-tête MP4 réel ("ftyp isom") : reconnu comme video/mp4 par l'analyse du contenu
        $mp4 = pack('N', 24).'ftypisom'.pack('N', 512).'isomiso2'.pack('N', 16).'mdat'.str_repeat("\0", 8);

        Livewire::actingAs($this->admin)->test(Editor::class)
            ->set('form.title', 'Appartement 3 pièces à Cocody')
            ->set('form.type', 'appartement')
            ->set('form.rooms', 3)
            ->set('form.price', '350 000')
            ->call('next')->assertHasNoErrors()
            ->set('form.commune', 'Cocody')
            ->set('form.quartier', 'Angré')
            ->call('next')->assertHasNoErrors()
            ->set('form.bedrooms', 2)
            ->set('form.bathrooms', 1)
            ->call('next')->assertHasNoErrors()
            ->set('upload', UploadedFile::fake()->image('salon.jpg', 1200, 900))
            ->set('upload', UploadedFile::fake()->createWithContent('visite.mp4', $mp4)->mimeType('video/mp4'))
            ->assertHasNoErrors()
            ->assertCount('videoOrder', 1)
            // Miniature capturée par le navigateur, envoyée juste après la vidéo
            ->set('posterUpload', UploadedFile::fake()->image('visite-miniature.jpg', 1920, 1080))
            ->assertCount('pendingPosters', 1)
            ->assertSet('lastVideoKey', null)
            ->call('next')->assertHasNoErrors()
            ->set('form.description', 'Appartement lumineux avec balcon, proche des commerces et des écoles.')
            ->call('save', 'publish')
            ->assertHasNoErrors();

        $property = Property::query()->firstOrFail();
        $video = $property->getFirstMedia('videos');
        $this->assertNotNull($video);
        $this->assertSame('video/mp4', $video->mime_type);
        Storage::disk('public')->assertExists($video->getPathRelativeToRoot());

        // Miniature enregistrée comme conversion "poster" (WebP, 1280 px max)
        $this->assertTrue($video->hasGeneratedConversion('poster'));
        $posterPath = \App\Support\MediaUrl::conversionPath($video, 'poster');
        Storage::disk('public')->assertExists($posterPath);
        [$width, $height] = getimagesize(Storage::disk('public')->path($posterPath));
        $this->assertSame([1280, 720], [$width, $height]);

        // Fiche publique : lecteur vidéo (hors production, via la route qui gère Range)
        $this->get(route('properties.show', $property))
            ->assertOk()
            ->assertSee('<video controls', false)
            ->assertSee(route('properties.video', $video), false)
            ->assertSee('poster="'.Storage::disk('public')->url($posterPath).'"', false);

        // Lecture par morceaux (Safari / iPhone) : 206 + Content-Range
        $this->get(route('properties.video', $video), ['Range' => 'bytes=0-9'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-9/'.$video->size)
            ->assertHeader('Content-Type', 'video/mp4');

        // Production : URL directe /storage (Nginx / Apache gèrent Range)
        $this->app['env'] = 'production';
        $this->assertStringContainsString('/storage/'.$video->getPathRelativeToRoot(), \App\Support\MediaUrl::video($video));
        $this->app['env'] = 'testing';

        // Annonce repassée en brouillon : vidéo inaccessible au public
        $property->update(['status' => PropertyStatus::Brouillon, 'published_at' => null]);
        auth()->logout();
        $this->get(route('properties.video', $video))->assertNotFound();
    }

    public function test_a_poster_without_a_pending_video_is_ignored(): void
    {
        Livewire::actingAs($this->admin)->test(Editor::class)
            ->set('posterUpload', UploadedFile::fake()->image('orpheline.jpg'))
            ->assertCount('pendingPosters', 0);
    }

    public function test_upload_limit_reflects_the_php_configuration(): void
    {
        $this->assertSame(2 * 1024 * 1024, \App\Support\UploadLimit::toBytes('2M'));
        $this->assertSame(512 * 1024, \App\Support\UploadLimit::toBytes('512K'));
        $this->assertSame(0, \App\Support\UploadLimit::toBytes('-1'));
        $this->assertLessThanOrEqual(100 * 1024 * 1024, \App\Support\UploadLimit::bytes(102400));
        $this->assertSame('100 Mo', \App\Support\UploadLimit::human(100 * 1024 * 1024));
    }

    public function test_publishing_requires_at_least_one_photo(): void
    {
        Livewire::actingAs($this->admin)->test(Editor::class)
            ->set('form.title', 'Maison basse 3 pièces à Songon')
            ->set('form.type', 'maison_basse')
            ->set('form.rooms', 3)
            ->set('form.price', 120000)
            ->set('form.commune', 'Songon')
            ->set('form.quartier', 'Agban')
            ->set('form.description', 'Maison basse dans une cour calme, compteur individuel, proche du goudron.')
            ->call('save', 'publish')
            ->assertHasErrors('media')
            ->assertSet('step', 4);

        $this->assertDatabaseCount('properties', 0);
    }

    public function test_draft_can_be_saved_without_photos_and_edited(): void
    {
        Livewire::actingAs($this->admin)->test(Editor::class)
            ->set('form.title', 'Studio meublé au Plateau')
            ->set('form.type', 'studio')
            ->set('form.price', 1200000)
            ->set('form.commune', 'Plateau')
            ->set('form.quartier', 'Plateau Centre')
            ->set('form.description', 'Studio meublé climatisé avec vue lagune et parking en sous-sol.')
            ->call('save', 'draft')
            ->assertHasNoErrors();

        $property = Property::query()->firstOrFail();
        $this->assertSame(PropertyStatus::Brouillon, $property->status);
        $this->assertNull($property->published_at);

        Livewire::actingAs($this->admin)->test(Editor::class, ['property' => $property])
            ->assertSet('form.title', 'Studio meublé au Plateau')
            ->set('form.price', 1100000)
            ->call('save', 'keep')
            ->assertHasNoErrors();

        $this->assertSame(1100000, $property->fresh()->price);
        $this->assertSame('studio-plateau-plateau-centre', $property->fresh()->slug); // slug stable (type et adresse inchangés)
    }

    public function test_existing_gallery_can_be_reordered_and_cleaned(): void
    {
        $property = Property::factory()->create();
        $cover = $property->addMedia(UploadedFile::fake()->image('cover.jpg'))->toMediaCollection('cover');
        $a = $property->addMedia(UploadedFile::fake()->image('a.jpg'))->toMediaCollection('images');
        $b = $property->addMedia(UploadedFile::fake()->image('b.jpg'))->toMediaCollection('images');

        Livewire::actingAs($this->admin)->test(Editor::class, ['property' => $property])
            ->assertSet('imageOrder', ["media:{$cover->id}", "media:{$a->id}", "media:{$b->id}"])
            ->assertSet('coverKey', "media:{$cover->id}")
            ->call('goToStep', 4)
            ->assertSee('Couverture')
            ->call('sortImages', "media:{$b->id}", 0)
            ->call('setCover', "media:{$b->id}")
            ->call('removeImage', "media:{$cover->id}")
            ->call('save', 'keep')
            ->assertHasNoErrors();

        $property->refresh();
        $this->assertSame($b->id, $property->getFirstMedia('cover')->id);
        $this->assertSame([$a->id], $property->getMedia('images')->pluck('id')->all());
        $this->assertDatabaseMissing('media', ['id' => $cover->id]);
    }

    public function test_media_limits_are_enforced(): void
    {
        $component = Livewire::actingAs($this->admin)->test(Editor::class)
            ->set('imageOrder', array_map(fn ($i) => 'media:'.$i, range(1, 30)))
            ->set('upload', UploadedFile::fake()->image('trop.jpg'))
            ->assertDispatched('toast');

        $this->assertCount(30, $component->get('imageOrder'));
        $this->assertCount(0, $component->get('pendingImages'));
    }
}
