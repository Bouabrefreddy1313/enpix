<?php

namespace App\Console\Commands;

use App\Models\Guide;
use App\Models\Redirect;
use App\Models\SeoPage;
use App\Services\Seo\SitemapGenerator;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Liens cassés : chaque URL des sitemaps, chaque lien interne des guides et des textes SEO,
 * et chaque cible de redirection sont appelés EN INTERNE (sans réseau) ; on signale tout ce qui
 * ne répond pas 200 (ou 301 pour les redirections) ainsi que les chaînes de redirections.
 */
class CheckBrokenLinks extends Command
{
    protected $signature = 'seo:check-links {--limit=2000 : nombre maximal d\'URL testées}';

    protected $description = 'Détecte les liens internes cassés (sitemaps, guides, textes SEO, redirections)';

    public function handle(SitemapGenerator $sitemaps): int
    {
        Auth::logout();
        $urls = collect();

        foreach (SitemapGenerator::SITEMAPS as $name) {
            preg_match_all('#<loc>(.*?)</loc>#', $sitemaps->sitemap($name), $m);
            $urls = $urls->merge(collect($m[1])->map(fn ($u) => ['url' => html_entity_decode($u), 'from' => 'sitemap '.$name]));
        }

        $texts = Guide::query()->get(['slug', 'body', 'status'])->map(fn ($g) => ['text' => (string) $g->body, 'from' => 'guide '.$g->slug.($g->status === 'publie' ? '' : ' (brouillon)')])
            ->merge(SeoPage::query()->get(['path', 'intro', 'bottom_content'])->map(fn ($p) => ['text' => $p->intro.' '.$p->bottom_content, 'from' => 'texte SEO '.$p->path]));

        foreach ($texts as $text) {
            preg_match_all('#\]\((/[^)\s]*)\)|href="(/[^"]*)"#', $text['text'], $m);
            foreach (array_filter(array_merge($m[1], $m[2])) as $path) {
                $urls->push(['url' => url($path), 'from' => $text['from']]);
            }
        }

        // Redirections : l'ancienne adresse doit aboutir en UNE étape à une page 200 (ou 410 voulu)
        $chains = [];
        foreach (Redirect::query()->where('status_code', '<', 400)->get(['from_path', 'to_path']) as $redirect) {
            $response = app()->handle(Request::create($redirect->from_path, 'GET'));
            $target = $response->headers->get('Location');
            if ($response->isRedirection() && $target && ($next = $this->status($target)) !== 200) {
                $chains[] = [$next, $redirect->from_path.' → '.parse_url($target, PHP_URL_PATH), 'chaîne de redirections'];
            }
        }

        $urls = $urls->unique('url')->take((int) $this->option('limit'));
        $broken = [];
        $bar = $this->output->createProgressBar($urls->count());

        foreach ($urls as $item) {
            $status = $this->status($item['url']);
            if ($status !== 200) {
                $broken[] = [$status, parse_url($item['url'], PHP_URL_PATH), $item['from']];
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $broken = array_merge($broken, $chains);

        if (! $broken) {
            $this->info($urls->count().' URL testées : aucun lien cassé.');

            return self::SUCCESS;
        }

        $this->table(['Code', 'URL', 'Trouvée dans'], $broken);
        $this->warn(count($broken).' problème(s) sur '.$urls->count().' URL.');

        return self::FAILURE;
    }

    private function status(string $url): int
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);

        try {
            $response = app()->handle(Request::create($path.($query ? '?'.$query : ''), 'GET'));

            return $response->getStatusCode();
        } catch (\Throwable) {
            return 500;
        }
    }
}
