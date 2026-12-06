<?php

namespace Bale\Niran\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Peta tenant Bale ke monitor UptimeRobot.
 *
 * Tidak menyimpan status monitor: status selalu dibaca dari cache API supaya
 * tidak ada dua sumber kebenaran yang bisa berbeda.
 */
class NiranMonitor extends Model
{
    use HasUuids;

    protected $table = 'niran_monitors';

    protected $fillable = [
        'bale_id',
        'monitor_id',
    ];

    /**
     * Monitor yang dipetakan ke satu tenant, atau null bila tabel belum dimigrasi.
     */
    public static function monitorIdFor(string $baleId): ?string
    {
        if (! Schema::hasTable('niran_monitors')) {
            return null;
        }

        return static::query()->where('bale_id', $baleId)->value('monitor_id');
    }

    /**
     * Simpan/hapus pemetaan. Null/string kosong menghapus pemetaan.
     */
    public static function assign(string $baleId, ?string $monitorId): void
    {
        if (! Schema::hasTable('niran_monitors')) {
            return;
        }

        if (blank($monitorId)) {
            static::query()->where('bale_id', $baleId)->delete();

            return;
        }

        static::updateOrCreate(
            ['bale_id' => $baleId],
            ['monitor_id' => $monitorId]
        );
    }
}
