<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Retrait de la « résidence meublée » (location à la nuit) : les annonces de ce type ou à prix par nuit
 * passent en statut "archive" (conservées en base, invisibles au public, 301 vers la page commune).
 * Statut d'origine gardé dans flags.legacy.short_stay_status : down() le restaure.
 */
return new class extends Migration
{
    public function up(): void
    {
        $log = [];

        DB::table('properties')
            ->where(fn ($q) => $q->where('type', 'residence_meublee')->orWhere('lease_duration', 'courte_duree')->orWhereNotNull('nightly_price'))
            ->where('status', '!=', 'archive')
            ->orderBy('id')
            ->get(['id', 'reference', 'title', 'status', 'flags'])
            ->each(function ($row) use (&$log) {
                $flags = json_decode((string) $row->flags, true) ?: [];
                $flags['legacy']['short_stay_status'] = $row->status;

                DB::table('properties')->where('id', $row->id)->update(['status' => 'archive', 'flags' => json_encode($flags)]);
                $log[] = "#{$row->id} {$row->reference} « {$row->title} » ({$row->status} → archive)";
            });

        File::append(storage_path('logs/location-migration.log'), "\n[".now()."] Résidences meublées / location à la nuit archivées : ".count($log)."\n".implode("\n", $log)."\n");
    }

    public function down(): void
    {
        DB::table('properties')->where('status', 'archive')->whereNotNull('flags')->orderBy('id')->get(['id', 'flags'])
            ->each(function ($row) {
                $flags = json_decode((string) $row->flags, true) ?: [];
                if (isset($flags['legacy']['short_stay_status'])) {
                    $status = $flags['legacy']['short_stay_status'];
                    unset($flags['legacy']['short_stay_status']);
                    DB::table('properties')->where('id', $row->id)->update(['status' => $status, 'flags' => json_encode($flags)]);
                }
            });
    }
};
