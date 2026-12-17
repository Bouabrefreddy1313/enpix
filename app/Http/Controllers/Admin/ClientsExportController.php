<?php

namespace App\Http\Controllers\Admin;

use App\Queries\ClientDirectory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export CSV des clients (mêmes filtres que la liste). Compatible Excel FR : UTF-8 avec BOM, séparateur ";".
 */
class ClientsExportController
{
    private const COLUMNS = [
        'Nom', 'Téléphone', 'E-mail', 'Inscrit le', 'Dernière activité',
        'Dernier message', 'Conversations', 'Messages envoyés', 'Favoris',
    ];

    public function __invoke(Request $request): StreamedResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $query = ClientDirectory::query((string) $request->query('q', ''), (string) $request->query('tri', 'recent'));
        $filename = 'clients-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM : accents corrects dans Excel
            fputcsv($out, self::COLUMNS, ';');

            $query->chunk(500, function ($clients) use ($out) {
                foreach ($clients as $client) {
                    fputcsv($out, array_map([$this, 'cell'], [
                        $client->name,
                        $client->phone ? \App\Support\PhoneNumber::format($client->phone) : '',
                        $client->email,
                        $client->created_at?->format('d/m/Y H:i'),
                        $client->last_seen_at?->format('d/m/Y H:i'),
                        $client->conversations_max_last_message_at ? \Illuminate\Support\Carbon::parse($client->conversations_max_last_message_at)->format('d/m/Y H:i') : '',
                        $client->conversations_count,
                        $client->sent_messages_count,
                        $client->favorites_count,
                    ]), ';');
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralise les formules (=, +, -, @) : protection contre l'injection CSV dans Excel. */
    private function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
