<?php

namespace App\Console\Commands;

use App\Models\Property;
use Illuminate\Console\Command;

/** Rapport des annonces archivées lors du recentrage sur la location (ventes, terrains, bureaux, magasins). */
class ArchiveReport extends Command
{
    protected $signature = 'location:archive-report';

    protected $description = 'Liste les annonces archivées par le recentrage sur la location';

    public function handle(): int
    {
        $rows = Property::withTrashed()->where('status', 'archive')->orderBy('id')
            ->get(['id', 'reference', 'title', 'type', 'commune', 'flags', 'deleted_at'])
            ->map(fn (Property $p) => [
                $p->id,
                $p->reference,
                \Illuminate\Support\Str::limit($p->title, 40),
                $p->flags['legacy']['type'] ?? $p->getRawOriginal('type'),
                $p->flags['legacy']['transaction'] ?? '—',
                $p->flags['legacy']['status'] ?? '—',
                $p->commune,
            ]);

        $this->table(['#', 'Réf.', 'Titre', 'Type d\'origine', 'Transaction', 'Statut d\'origine', 'Commune'], $rows);
        $this->info($rows->count().' annonce(s) archivée(s) — conservées en base, invisibles au public (301 vers la page commune).');
        $this->line('Journal complet : storage/logs/location-migration.log');

        return self::SUCCESS;
    }
}
