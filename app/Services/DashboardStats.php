<?php

namespace App\Services;

use App\Enums\DeviceType;
use App\Enums\PropertyType;
use App\Enums\TrafficSource;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques du tableau de bord pour une période [from, to].
 * Toutes les requêtes agrégées sont mises en cache 10 minutes (clé = nom + période).
 */
class DashboardStats
{
    public const CACHE_SECONDS = 600;

    public const PERIODS = [
        'aujourdhui' => "Aujourd'hui",
        '7j' => '7 jours',
        '30j' => '30 jours',
        '12m' => '12 mois',
        'perso' => 'Personnalisée',
    ];

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    /** Période nommée (ou personnalisée du … au …). Les bornes sont stables sur la journée → cache efficace. */
    public static function for(string $period, ?string $start = null, ?string $end = null): self
    {
        $today = CarbonImmutable::today();

        return match ($period) {
            'aujourdhui' => new self($today, $today->endOfDay()),
            '7j' => new self($today->subDays(6), $today->endOfDay()),
            '12m' => new self($today->subMonths(11)->startOfMonth(), $today->endOfDay()),
            'perso' => self::custom($start, $end),
            default => new self($today->subDays(29), $today->endOfDay()),
        };
    }

    private static function custom(?string $start, ?string $end): self
    {
        try {
            $from = CarbonImmutable::parse((string) $start)->startOfDay();
            $to = CarbonImmutable::parse((string) $end)->endOfDay();
        } catch (\Throwable) {
            return self::for('30j');
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        // Bornes raisonnables : 2 ans maximum, pas dans le futur
        $to = $to->min(CarbonImmutable::today()->endOfDay());
        $from = $from->max($to->subYears(2)->startOfDay());

        return new self($from, $to);
    }

    /** Période précédente de même durée, juste avant. */
    public function previous(): self
    {
        $seconds = $this->from->diffInSeconds($this->to) + 1;

        return new self($this->from->subSeconds((int) $seconds), $this->from->subSecond());
    }

    /** Granularité du graphique des visites : heure (1 jour), mois (> 3 mois) ou jour. */
    public function granularity(): string
    {
        $days = (int) $this->from->diffInDays($this->to) + 1;

        return match (true) {
            $days <= 1 => 'hour',
            $days > 92 => 'month',
            default => 'day',
        };
    }

    private function remember(string $name, callable $callback): mixed
    {
        $key = sprintf('dashboard:%s:%s:%s', $name, $this->from->timestamp, $this->to->timestamp);

        return Cache::remember($key, self::CACHE_SECONDS, $callback);
    }

    /** Requête de base (sans casts Eloquent) sur les visites de la période. */
    private function visits(): \Illuminate\Database\Query\Builder
    {
        return DB::table('page_visits')->whereBetween('page_visits.created_at', [$this->from, $this->to]);
    }

    /* =============================== KPI =============================== */

    /** @return array<string, int> */
    public function totals(): array
    {
        return $this->remember('totals', fn () => [
            'visitors' => (int) $this->visits()->distinct()->count('visitor_id'),
            'views' => (int) $this->visits()->count(),
            'conversations' => Conversation::query()->whereBetween('created_at', [$this->from, $this->to])->count(),
            'messages_received' => Message::query()
                ->whereBetween('messages.created_at', [$this->from, $this->to])
                ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->whereColumn('messages.sender_id', 'conversations.user_id')
                ->count(),
            'published' => Property::query()->whereBetween('published_at', [$this->from, $this->to])->count(),
            'clients' => User::role(User::ROLE_CLIENT)->whereBetween('users.created_at', [$this->from, $this->to])->count(),
        ]);
    }

    /**
     * Cartes KPI avec évolution par rapport à la période précédente.
     *
     * @return list<array{key: string, label: string, value: int, change: ?float, hint: ?string, icon: string, url: ?string}>
     */
    public function kpis(): array
    {
        $now = $this->totals();
        $before = $this->previous()->totals();

        $change = fn (string $key) => match (true) {
            $before[$key] === 0 && $now[$key] === 0 => 0.0,
            $before[$key] === 0 => null, // "Nouveau" : pas de base de comparaison
            default => round(($now[$key] - $before[$key]) / $before[$key] * 100, 1),
        };

        $unread = (int) Conversation::query()->sum('admin_unread_count'); // instantané (non mis en cache)

        return [
            ['key' => 'visitors', 'label' => 'Visiteurs uniques', 'value' => $now['visitors'], 'change' => $change('visitors'), 'hint' => null, 'icon' => 'users', 'url' => null],
            ['key' => 'views', 'label' => 'Pages vues', 'value' => $now['views'], 'change' => $change('views'), 'hint' => null, 'icon' => 'eye', 'url' => null],
            ['key' => 'conversations', 'label' => 'Nouvelles conversations', 'value' => $now['conversations'], 'change' => $change('conversations'), 'hint' => null, 'icon' => 'chat-bubble-left-right', 'url' => route('admin.conversations.index')],
            ['key' => 'unread', 'label' => 'Messages non lus', 'value' => $unread, 'change' => null, 'hint' => $now['messages_received'].' reçu(s) sur la période', 'icon' => 'envelope', 'url' => route('admin.conversations.index', ['onglet' => 'non-lues'])],
            ['key' => 'published', 'label' => 'Annonces publiées', 'value' => $now['published'], 'change' => $change('published'), 'hint' => Property::query()->published()->count().' en ligne', 'icon' => 'home-modern', 'url' => route('admin.properties.index')],
            ['key' => 'clients', 'label' => 'Nouveaux clients', 'value' => $now['clients'], 'change' => $change('clients'), 'hint' => null, 'icon' => 'user-plus', 'url' => route('admin.clients.index')],
        ];
    }

    /* ============================= Graphiques ============================= */

    /** @return array{labels: list<string>, visitors: list<int>, views: list<int>} */
    public function visitsSeries(): array
    {
        return $this->remember('series', function () {
            $granularity = $this->granularity();
            $bucket = $this->bucketExpression($granularity);

            $rows = $this->visits()
                ->selectRaw("{$bucket} as bucket, count(*) as views, count(distinct visitor_id) as visitors")
                ->groupBy('bucket')
                ->get()
                ->keyBy('bucket');

            [$keys, $labels] = $this->buckets($granularity);

            return [
                'labels' => $labels,
                'visitors' => array_map(fn ($k) => (int) ($rows[$k]->visitors ?? 0), $keys),
                'views' => array_map(fn ($k) => (int) ($rows[$k]->views ?? 0), $keys),
            ];
        });
    }

    /** @return array{labels: list<string>, data: list<int>} */
    public function sources(): array
    {
        return $this->remember('sources', function () {
            $counts = $this->visits()->select('source', DB::raw('count(distinct visitor_id) as total'))->groupBy('source')->pluck('total', 'source');

            $rows = collect(TrafficSource::cases())
                ->map(fn ($s) => ['label' => $s->label(), 'total' => (int) ($counts[$s->value] ?? 0)])
                ->filter(fn ($r) => $r['total'] > 0)
                ->sortByDesc('total')->values();

            return ['labels' => $rows->pluck('label')->all(), 'data' => $rows->pluck('total')->all()];
        });
    }

    /** @return array{labels: list<string>, data: list<int>, pwa: int} */
    public function devices(): array
    {
        return $this->remember('devices', function () {
            $counts = $this->visits()->select('device', DB::raw('count(distinct visitor_id) as total'))->groupBy('device')->pluck('total', 'device');

            return [
                'labels' => array_map(fn ($d) => $d->label(), DeviceType::cases()),
                'data' => array_map(fn ($d) => (int) ($counts[$d->value] ?? 0), DeviceType::cases()),
                'pwa' => (int) $this->visits()->where('is_pwa', true)->distinct()->count('visitor_id'),
            ];
        });
    }

    /** Pages vues par heure de la journée (0 h → 23 h). @return array{labels: list<string>, data: list<int>} */
    public function peakHours(): array
    {
        return $this->remember('hours', function () {
            $hour = $this->isSqlite() ? "cast(strftime('%H', created_at) as integer)" : 'hour(created_at)';
            $counts = $this->visits()->selectRaw("{$hour} as h, count(*) as total")->groupBy('h')->pluck('total', 'h');

            return [
                'labels' => array_map(fn ($h) => $h.' h', range(0, 23)),
                'data' => array_map(fn ($h) => (int) ($counts[$h] ?? 0), range(0, 23)),
            ];
        });
    }

    /* ============================== Classements ============================== */

    /**
     * Top 10 des annonces les plus vues, avec conversations générées et taux de contact.
     *
     * @return Collection<int, array{property: Property, views: int, conversations: int, rate: float}>
     */
    public function topProperties(): Collection
    {
        $rows = $this->remember('top-properties', fn () => $this->visits()
            ->whereNotNull('property_id')
            ->select('property_id', DB::raw('count(*) as views'))
            ->groupBy('property_id')
            ->orderByDesc('views')
            ->limit(10)
            ->get()
            ->map(fn ($r) => ['id' => (int) $r->property_id, 'views' => (int) $r->views])
            ->all());

        $ids = array_column($rows, 'id');

        $conversations = Conversation::query()
            ->whereIn('property_id', $ids)
            ->whereBetween('created_at', [$this->from, $this->to])
            ->select('property_id', DB::raw('count(*) as total'))
            ->groupBy('property_id')
            ->pluck('total', 'property_id');

        $properties = Property::withTrashed()
            ->with(['media' => fn ($q) => $q->where('collection_name', 'cover')])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        return collect($rows)
            ->filter(fn ($r) => $properties->has($r['id']))
            ->map(function ($r) use ($properties, $conversations) {
                $count = (int) ($conversations[$r['id']] ?? 0);

                return [
                    'property' => $properties[$r['id']],
                    'views' => $r['views'],
                    'conversations' => $count,
                    'rate' => $r['views'] > 0 ? round($count / $r['views'] * 100, 1) : 0.0,
                ];
            })
            ->values();
    }

    /** @return list<array{label: string, total: int}> */
    public function topCommunes(): array
    {
        return $this->remember('communes', fn () => $this->visits()
            ->join('properties', 'properties.id', '=', 'page_visits.property_id')
            ->select('properties.commune as label', DB::raw('count(*) as total'))
            ->groupBy('properties.commune')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($r) => ['label' => $r->label, 'total' => (int) $r->total])
            ->all());
    }

    /** @return list<array{label: string, total: int}> */
    public function topTypes(): array
    {
        return $this->remember('types', fn () => $this->visits()
            ->join('properties', 'properties.id', '=', 'page_visits.property_id')
            ->select('properties.type as type', DB::raw('count(*) as total'))
            ->groupBy('properties.type')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => ['label' => PropertyType::tryFrom($r->type)?->label() ?? $r->type, 'total' => (int) $r->total])
            ->all());
    }

    /* ============================== Outils ============================== */

    private function isSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }

    private function bucketExpression(string $granularity): string
    {
        $formats = ['hour' => ['%Y-%m-%d %H', '%Y-%m-%d %H'], 'day' => ['%Y-%m-%d', '%Y-%m-%d'], 'month' => ['%Y-%m', '%Y-%m']];
        [$sqlite, $mysql] = $formats[$granularity];

        return $this->isSqlite()
            ? "strftime('{$sqlite}', created_at)"
            : "date_format(created_at, '{$mysql}')";
    }

    /** Toutes les tranches de la période (y compris vides) : [clés SQL, libellés]. */
    private function buckets(string $granularity): array
    {
        $keys = [];
        $labels = [];

        if ($granularity === 'hour') {
            foreach (range(0, 23) as $h) {
                $keys[] = $this->from->setTime($h, 0)->format('Y-m-d H');
                $labels[] = $h.' h';
            }

            return [$keys, $labels];
        }

        $interval = $granularity === 'month' ? '1 month' : '1 day';
        $start = $granularity === 'month' ? $this->from->startOfMonth() : $this->from->startOfDay();

        foreach (CarbonPeriod::create($start, $interval, $this->to) as $date) {
            $keys[] = $date->format($granularity === 'month' ? 'Y-m' : 'Y-m-d');
            $labels[] = $granularity === 'month' ? $date->translatedFormat('M Y') : $date->translatedFormat('j M');
        }

        return [$keys, $labels];
    }
}
