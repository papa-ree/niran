<?php

namespace Bale\Niran\Support;

enum MonitorStatus: string
{
    case Up = 'up';
    case Down = 'down';
    case Paused = 'paused';
    case Pending = 'pending';

    /**
     * Terima nilai v3 (PAUSED/STARTED/UP/LOOKS_DOWN/DOWN) dan v2 (angka)
     * sekaligus, karena bentuk respons bisa berbeda antar akun/versi.
     */
    public static function fromRaw(mixed $raw): self
    {
        if (is_numeric($raw)) {
            return match ((int) $raw) {
                0 => self::Paused,
                2 => self::Up,
                8, 9 => self::Down,
                default => self::Pending,
            };
        }

        return match (strtoupper((string) $raw)) {
            'UP' => self::Up,
            'DOWN', 'LOOKS_DOWN', 'SEEMS_DOWN' => self::Down,
            'PAUSED' => self::Paused,
            default => self::Pending,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Up => __('Operasional'),
            self::Down => __('Gangguan'),
            self::Paused => __('Dijeda'),
            self::Pending => __('Menunggu'),
        };
    }

    public function isHealthy(): bool
    {
        return $this === self::Up;
    }
}
