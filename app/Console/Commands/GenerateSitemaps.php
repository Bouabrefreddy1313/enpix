<?php

namespace App\Console\Commands;

use App\Services\Seo\SitemapGenerator;
use Illuminate\Console\Command;

class GenerateSitemaps extends Command
{
    protected $signature = 'seo:sitemap';

    protected $description = 'Régénère les sitemaps XML (annonces, pages de location, guides, pages)';

    public function handle(): int
    {
        SitemapGenerator::forget(regenerate: true);

        foreach (app(SitemapGenerator::class)->counts() as $name => $count) {
            $this->line(sprintf('  %-16s %d URL', $name, $count));
        }

        $this->info('Sitemaps régénérés : '.route('sitemap'));

        return self::SUCCESS;
    }
}
