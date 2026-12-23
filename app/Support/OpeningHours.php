<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Horaires de l'agence (Admin → Paramètres) : agency.horaires = [1 => ['08:00', '18:00'], …, 7 => null]
 * (1 = lundi … 7 = dimanche, null = fermé). Sans horaires renseignés, l'agence est considérée ouverte.
 */
final class OpeningHours
{
    public const DAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    /** @return array<int, array{0: string, 1: string}|null> */
    public static function schedule(): array
    {
        $raw = Settings::get('agency.horaires');
        $raw = is_string($raw) ? json_decode($raw, true) : $raw;

        $out = [];
        foreach (self::DAYS as $day => $name) {
            $slot = $raw[$day] ?? $raw[(string) $day] ?? null;
            $out[$day] = is_array($slot) && preg_match('/^\d{2}:\d{2}$/', $slot[0] ?? '') && preg_match('/^\d{2}:\d{2}$/', $slot[1] ?? '') && $slot[0] < $slot[1]
                ? [$slot[0], $slot[1]] : null;
        }

        return $out;
    }

    public static function configured(): bool
    {
        return collect(self::schedule())->filter()->isNotEmpty();
    }

    public static function isOpen(?CarbonInterface $at = null): bool
    {
        if (! self::configured()) {
            return true;
        }

        $at = CarbonImmutable::instance($at ?? now());
        $slot = self::schedule()[$at->dayOfWeekIso];

        return $slot !== null && $at->format('H:i') >= $slot[0] && $at->format('H:i') < $slot[1];
    }

    /** Prochaine ouverture (dans les 7 jours). */
    public static function nextOpening(?CarbonInterface $at = null): ?CarbonImmutable
    {
        $at = CarbonImmutable::instance($at ?? now());

        for ($i = 0; $i <= 7; $i++) {
            $day = $at->addDays($i);
            if ($slot = self::schedule()[$day->dayOfWeekIso]) {
                $open = $day->setTimeFromTimeString($slot[0]);
                if ($open->gt($at)) {
                    return $open;
                }
            }
        }

        return null;
    }

    /** « Nous sommes fermés, nous vous répondrons demain dès 8 h. » */
    public static function closedMessage(?CarbonInterface $at = null): string
    {
        $at = CarbonImmutable::instance($at ?? now());
        $next = self::nextOpening($at);

        if (! $next) {
            return 'Nous sommes fermés pour le moment, nous vous répondrons dès notre retour.';
        }

        $when = match (true) {
            $next->isSameDay($at) => 'aujourd\'hui',
            $next->isSameDay($at->addDay()) => 'demain',
            default => self::DAYS[$next->dayOfWeekIso],
        };
        $hour = (int) $next->format('G').' h'.($next->format('i') !== '00' ? ' '.$next->format('i') : '');

        return "Nous sommes fermés, nous vous répondrons {$when} dès {$hour}.";
    }

    /** « Lundi au vendredi : 8 h – 18 h · Samedi : 9 h – 13 h » (horaires saisis, regroupés). */
    public static function summary(): ?string
    {
        if (! self::configured()) {
            return Settings::get('agency.hours');
        }

        $fmt = fn (string $t) => (int) substr($t, 0, 2).' h'.(substr($t, 3) !== '00' ? ' '.substr($t, 3) : '');
        $groups = [];
        foreach (self::schedule() as $day => $slot) {
            $key = $slot ? $slot[0].'-'.$slot[1] : 'ferme';
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['key'] === $key && end($groups[$last]['days']) === $day - 1) {
                $groups[$last]['days'][] = $day;
            } else {
                $groups[] = ['key' => $key, 'days' => [$day], 'slot' => $slot];
            }
        }

        return collect($groups)->filter(fn ($g) => $g['slot'])->map(function ($g) use ($fmt) {
            $first = ucfirst(self::DAYS[$g['days'][0]]);
            $days = count($g['days']) > 1 ? $first.' au '.self::DAYS[end($g['days'])] : $first;

            return $days.' : '.$fmt($g['slot'][0]).' – '.$fmt($g['slot'][1]);
        })->implode(' · ');
    }
}
