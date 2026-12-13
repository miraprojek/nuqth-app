<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ruang kelas/belajar (minimal; diperluas Sarpras Fase 8, D-027). Unit null = dipakai bersama.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode
 * @property string $nama
 * @property int|null $kapasitas
 * @property-read Unit|null $unit
 */
class Ruang extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ruang';

    public const KOLOM = ['unit_id', 'kode', 'nama', 'kapasitas'];

    protected $fillable = self::KOLOM;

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
