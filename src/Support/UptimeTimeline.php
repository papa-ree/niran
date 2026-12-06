<?php

namespace Bale\Niran\Support;

use Illuminate\Support\Carbon;

/**
 * Mengubah daftar insiden menjadi 24 sel per jam untuk strip uptime.
 */
final class UptimeTimeline
{
    /**
     * @param  array<int, array<string, mixed>>  $incidents
     * @return array<int, array{at: Carbon, down: int, reason: ?string, state: string}>
     */
    public static function hours(array $incidents, ?Carbon $now = null, int $hours = 24): array
    {
        $now = ($now ?? Carbon::now())->copy();
        $start = $now->copy()->startOfHour()->subHours($hours - 1);

        $buckets = [];

        for ($i = 0; $i < $hours; $i++) {
            $buckets[] = ['at' => $start->copy()->addHours($i), 'down' => 0, 'reason' => null];
        }

        foreach ($incidents as $incident) {
            $from = self::time($incident['started_at'] ?? null);

            if ($from === null) {
                continue;
            }

            $to = self::time($incident['resolved_at'] ?? null) ?? $now->copy();

            foreach ($buckets as &$bucket) {
                $bucketEnd = $bucket['at']->copy()->addHour();
                $overlap = min($to, $bucketEnd)->getTimestamp() - max($from, $bucket['at'])->getTimestamp();

                if ($overlap <= 0) {
                    continue;
                }

                if ($overlap > $bucket['down']) {
                    $bucket['reason'] = filled($incident['reason'] ?? null) ? (string) $incident['reason'] : null;
                }

                $bucket['down'] = min(3600, $bucket['down'] + $overlap);
            }

            unset($bucket);
        }

        foreach ($buckets as &$bucket) {
            $bucket['state'] = match (true) {
                $bucket['down'] >= 3600 => 'down',
                $bucket['down'] > 0 => 'partial',
                default => 'up',
            };
        }

        return $buckets;
    }

    /**
     * @param  array<int, array<string, mixed>>  $incidents
     * @return array<int, array{at: Carbon, down: int}>
     */
    public static function days(array $incidents, ?Carbon $now = null, int $days = 7): array
    {
        $now = ($now ?? Carbon::now())->copy();
        $start = $now->copy()->startOfDay()->subDays($days - 1);

        $buckets = [];

        for ($i = 0; $i < $days; $i++) {
            $buckets[] = ['at' => $start->copy()->addDays($i), 'down' => 0];
        }

        foreach ($incidents as $incident) {
            $from = self::time($incident['started_at'] ?? null);

            if ($from === null) {
                continue;
            }

            $to = self::time($incident['resolved_at'] ?? null) ?? $now->copy();

            foreach ($buckets as &$bucket) {
                $bucketEnd = $bucket['at']->copy()->addDay();
                $overlap = min($to, $bucketEnd)->getTimestamp() - max($from, $bucket['at'])->getTimestamp();

                if ($overlap <= 0) {
                    continue;
                }

                $bucket['down'] = min(86400, $bucket['down'] + $overlap);
            }

            unset($bucket);
        }

        return $buckets;
    }

    public static function duration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        $seconds = min($seconds, 86400);

        return match (true) {
            $seconds >= 3600 => sprintf('%dj %02dm', intdiv($seconds, 3600), intdiv($seconds % 3600, 60)),
            $seconds >= 60 => sprintf('%dm %02ds', intdiv($seconds, 60), $seconds % 60),
            default => sprintf('%ds', $seconds),
        };
    }

    private static function time(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
