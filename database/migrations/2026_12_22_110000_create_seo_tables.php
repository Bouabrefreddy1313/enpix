<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * SEO : redirections 301, textes des pages commune / quartier / type, paramètres du site, guides,
 * champs SEO des annonces et nouveaux slugs (/annonce/{slug}-{référence}).
 * Sûre en production : nouvelles tables + colonnes nullables ; chaque ancienne URL d'annonce
 * (/annonces/{ancien-slug}) reçoit une redirection 301 vers la nouvelle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 191)->unique();   // chemin sans domaine, en minuscules : /annonces/villa-cocody
            $table->string('to_path', 500);                // chemin ou URL absolue
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->boolean('automatic')->default(false);  // créée par le site (changement de slug…)
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seo_pages', function (Blueprint $table) {
            $table->id();
            $table->string('path', 191)->unique();         // /location/cocody/appartement-3-pieces
            $table->string('title', 70)->nullable();
            $table->string('meta_description', 170)->nullable();
            $table->string('h1', 120)->nullable();
            $table->text('intro')->nullable();
            $table->longText('bottom_content')->nullable();
            $table->json('faq')->nullable();               // [{"q": "...", "a": "..."}]
            $table->boolean('index')->nullable();          // null = automatique, true / false = forcé
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('slug', 191)->unique();
            $table->string('category', 20);                // quartiers | conseils | demarches
            $table->string('excerpt', 300)->nullable();
            $table->longText('body')->nullable();          // Markdown
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 15)->default('brouillon'); // brouillon | publie
            $table->timestamp('published_at')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();
            $table->json('faq')->nullable();
            $table->json('related_paths')->nullable();     // pages /location/... liées
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'published_at']);
            $table->index('category');
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->string('seo_title', 70)->nullable()->after('description');
            $table->string('seo_description', 170)->nullable()->after('seo_title');
        });

        // La référence rend l'URL unique : le slug n'a plus besoin de l'être (il décrit le logement)
        Schema::table('properties', function (Blueprint $table) {
            $table->dropUnique('properties_slug_unique');
            $table->index('slug');
        });

        $this->regenerateSlugs();
    }

    /** Slugs SEO (type, pièces, commune, quartier) + 301 depuis les anciennes URL /annonces/{slug}. */
    private function regenerateSlugs(): void
    {
        $labels = [
            'studio' => 'Studio', 'chambre_salon' => 'Chambre salon', 'appartement' => 'Appartement', 'maison_basse' => 'Maison basse',
            'villa' => 'Villa', 'duplex' => 'Duplex', 'residence_meublee' => 'Résidence meublée',
        ];
        $withRooms = ['appartement', 'maison_basse', 'villa', 'duplex'];
        $now = now();

        DB::table('properties')->orderBy('id')->chunkById(200, function ($rows) use ($labels, $withRooms, $now) {
            foreach ($rows as $row) {
                $parts = [$labels[$row->type] ?? $row->type];
                if ($row->rooms && in_array($row->type, $withRooms, true)) {
                    $parts[] = $row->rooms.' pieces';
                }
                $slug = Str::limit(Str::slug(implode(' ', [...$parts, $row->commune, $row->quartier])), 120, '') ?: 'logement';
                $newPath = '/annonce/'.$slug.'-'.Str::lower((string) $row->reference);

                DB::table('redirects')->updateOrInsert(
                    ['from_path' => Str::lower('/annonces/'.$row->slug)],
                    ['to_path' => $newPath, 'status_code' => 301, 'automatic' => true, 'created_at' => $now, 'updated_at' => $now],
                );

                DB::table('properties')->where('id', $row->id)->update(['slug' => $slug]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex(['slug']);
            $table->dropColumn(['seo_title', 'seo_description']);
        });

        // Slugs redevenus uniques (suffixe = id)
        DB::table('properties')->orderBy('id')->each(fn ($row) => DB::table('properties')->where('id', $row->id)->update(['slug' => $row->slug.'-'.$row->id]));

        Schema::table('properties', function (Blueprint $table) {
            $table->unique('slug');
        });

        Schema::dropIfExists('guides');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('seo_pages');
        Schema::dropIfExists('redirects');
    }
};
