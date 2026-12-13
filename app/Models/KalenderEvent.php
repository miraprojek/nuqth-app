<?php

namespace App\Models;

use App\Enums\JenisKalender;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Agenda kalender akademik (SPEC §6.1, §7.1). unit_id null = berlaku untuk semua unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property Carbon $tanggal_mulai
 * @property Carbon $tanggal_selesai
 * @property JenisKalender $jenis
 * @property string $judul
 * @property string|null $keterangan
 * @property-read Unit|null $unit
 */
class KalenderEvent extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $fillable = ['unit_id', 'tanggal_mulai', 'tanggal_selesai', 'jenis', 'judul', 'keterangan'];

    public const KOLOM = ['unit_id', 'tanggal_mulai', 'tanggal_selesai', 'jenis', 'judul', 'keterangan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'jenis' => JenisKalender::class,
        ];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
