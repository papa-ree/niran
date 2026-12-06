<?php

namespace Bale\Niran\Services;

use Bale\Niran\Support\MonitorStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Klien UptimeRobot v3.
 *
 * Semua monitor diambil sekali per TTL lalu dibaca dari cache. Paket gratis
 * hanya mengizinkan 10 permintaan/menit, jadi dashboard tidak boleh memanggil
 * API per monitor atau per muat halaman.
 */
class UptimeRobotClient
{
    public const CACHE_KEY = 'niran:monitors';

    public const FETCHED_AT_KEY = 'niran:monitors:fetched_at';

    public const LOCK_KEY = 'niran:monitors:lock';

    public const INCIDENTS_KEY = 'niran:incidents';

    public const DAY_STATS_KEY = 'niran:day-stats';

    public function __construct(
        private readonly string $apiUrl,
        private readonly ?string $apiKey,
        private readonly int $cacheTtl = 300,
        private readonly int $timeout = 10,
        private readonly int $pageLimit = 200,
    ) {}

    /**
     * @return array<int, array{id: string, name: string, url: ?string, status: string, label: string, since: mixed}>
     */
    public function monitors(): array
    {
        if (blank($this->apiKey)) {
            return [];
        }

        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached;
        }

        $lock = Cache::lock(self::LOCK_KEY, 15);

        if (! $lock->get()) {
            // Proses lain sedang menyegarkan; jangan ikut menembak API.
            return [];
        }

        try {
            $cached = Cache::get(self::CACHE_KEY);

            return is_array($cached) ? $cached : $this->refresh();
        } finally {
            $lock->release();
        }
    }

    public function lastFetchedAt(): ?Carbon
    {
        $value = Cache::get(self::FETCHED_AT_KEY);

        return $value ? Carbon::parse($value) : null;
    }

    /**
     * Insiden downtime seluruh akun. Satu panggilan dipakai ulang oleh semua tenant.
     *
     * @return array<int, array{id: string, monitor: string, started_at: mixed, resolved_at: mixed, reason: string}>
     */
    public function incidents(): array
    {
        if (blank($this->apiKey)) {
            return [];
        }

        return $this->remember(self::INCIDENTS_KEY, function (): array {
            // Jendela 7 hari: insiden yang masih berjalan bisa dimulai sebelum 24 jam terakhir.
            // shortcut: hanya halaman pertama (200 insiden); selebihnya baru perlu paginasi.
            $payload = $this->get('incidents', [
                'type' => 'Downtime',
                'limit' => 200,
                'started_after' => now()->subDays(7)->toIso8601String(),
            ]);

            return array_map(fn (array $incident): array => [
                'id' => (string) ($incident['id'] ?? ''),
                'monitor' => (string) ($incident['monitor']['id'] ?? ''),
                'started_at' => $incident['startedAt'] ?? null,
                'resolved_at' => $incident['resolvedAt'] ?? null,
                'reason' => (string) ($incident['reason'] ?? ''),
            ], $payload['data'] ?? []);
        });
    }

    /**
     * Ringkasan uptime seluruh akun untuk 24 jam terakhir.
     *
     * @return array<string, mixed>
     */
    public function dayStats(): array
    {
        if (blank($this->apiKey)) {
            return [];
        }

        return $this->remember(self::DAY_STATS_KEY, function (): array {
            $stats = $this->get('monitors/uptime-stats', ['timeFrame' => 'DAY']);

            // UptimeRobot v3 mengirim overallUptime sebagai rasio 0–1, bukan persen.
            if (isset($stats['overallUptime']) && (float) $stats['overallUptime'] <= 1) {
                $stats['overallUptime'] = (float) $stats['overallUptime'] * 100;
            }

            return $stats;
        });
    }

    /**
     * Ambil ulang dari API. Gagal jaringan tidak mengosongkan cache lama.
     *
     * @return array<int, array<string, mixed>>
     */
    public function refresh(): array
    {
        try {
            $monitors = $this->fetchAll();
        } catch (\Throwable $e) {
            report($e);

            return Cache::get(self::CACHE_KEY, []);
        }

        Cache::put(self::CACHE_KEY, $monitors, $this->cacheTtl);
        Cache::put(self::FETCHED_AT_KEY, now()->toIso8601String(), $this->cacheTtl);

        return $monitors;
    }

    /**
     * Baca dari cache, atau ambil sekali dengan kunci agar tidak menembak API bersamaan.
     *
     * @return array<int|string, mixed>
     */
    private function remember(string $key, callable $fetch): array
    {
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $lock = Cache::lock($key.':lock', 15);

        if (! $lock->get()) {
            return [];
        }

        try {
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return $cached;
            }

            try {
                $fresh = $fetch();
            } catch (\Throwable $e) {
                report($e);

                return [];
            }

            Cache::put($key, $fresh, $this->cacheTtl);

            return $fresh;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return Http::withToken((string) $this->apiKey)
            ->acceptJson()
            ->timeout($this->timeout)
            ->get(rtrim($this->apiUrl, '/').'/'.$path, $query)
            ->throw()
            ->json() ?? [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchAll(): array
    {
        $monitors = [];
        $url = rtrim($this->apiUrl, '/').'/monitors?limit='.$this->pageLimit;
        $pages = 0;

        // Batas halaman mencegah nextLink yang rusak/berulang membuat loop.
        while ($url !== null && $pages++ < 20) {
            $payload = Http::withToken((string) $this->apiKey)
                ->acceptJson()
                ->timeout($this->timeout)
                ->get($url)
                ->throw()
                ->json();

            foreach ($payload['data'] ?? [] as $monitor) {
                $monitors[] = $this->normalise($monitor);
            }

            $url = $payload['nextLink'] ?? null;
        }

        return $monitors;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalise(array $monitor): array
    {
        $status = MonitorStatus::fromRaw($monitor['status'] ?? null);

        return [
            'id' => (string) ($monitor['id'] ?? ''),
            'name' => (string) ($monitor['friendlyName'] ?? $monitor['friendly_name'] ?? 'Monitor'),
            'url' => $monitor['url'] ?? null,
            'status' => $status->value,
            'label' => $status->label(),
            'since' => $monitor['currentStateDuration'] ?? null,
        ];
    }
}
