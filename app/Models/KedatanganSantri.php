<?php

namespace App\Models;

use App\Enums\MetodeAbsen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Kedatangan santri kembali ke pondok setelah libur (SPEC §6.4). Satu baris per santri per libur.
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property int $kalender_event_id
 * @property Carbon $waktu_datang
 * @property bool $terlambat
 * @property MetodeAbsen $metode
 * @property int|null $perangkat_id
 * @property string|null $keterangan
 * @property string $kanal
 * @property int|null $dicatat_oleh
 * @property-read Santri $santri
 * @property-read KalenderEvent $libur
 */
class KedatanganSantri extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'kedatangan_santri';

    protected $fillable = ['santri_id', 'unit_id', 'kalender_event_id', 'waktu_datang', 'terlambat', 'metode', 'perangkat_id', 'keterangan', 'kanal', 'dicatat_oleh'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['waktu_datang' => 'datetime', 'terlambat' => 'boolean', 'metode' => MetodeAbsen::class];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<KalenderEvent, $this> */
    public function libur(): BelongsTo
    {
        return $this->belongsTo(KalenderEvent::class, 'kalender_event_id')->withoutGlobalScopes();
    }
}
