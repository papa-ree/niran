<?php

namespace Bale\Niran;

use Bale\Niran\Services\UptimeRobotClient;
use Illuminate\Support\Carbon;

class Niran
{
    public function __construct(private readonly UptimeRobotClient $client) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function monitors(): array
    {
        return $this->client->monitors();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function monitor(string|int|null $id): ?array
    {
        if ($id === null || $id === '') {
            return null;
        }

        foreach ($this->monitors() as $monitor) {
            if ((string) $monitor['id'] === (string) $id) {
                return $monitor;
            }
        }

        return null;
    }

    public function lastFetchedAt(): ?Carbon
    {
        return $this->client->lastFetchedAt();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function incidents(): array
    {
        return $this->client->incidents();
    }

    /**
     * @return array<string, mixed>
     */
    public function dayStats(): array
    {
        return $this->client->dayStats();
    }

    public function configured(): bool
    {
        return filled(config('niran.api_key'));
    }
}
