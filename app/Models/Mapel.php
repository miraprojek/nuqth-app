<?php

namespace App\Models;

use App\Enums\BahasaPengantar;
use App\Enums\KelompokMapel;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mata pelajaran diniyah & umum per unit (SPEC §6.1, §7.3).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $kode
 * @property string $nama
 * @property string|null $nama_arab
 * @property KelompokMapel $kelompok
 * @property int $kkm
 * @property BahasaPengantar $bahasa_pengantar
 * @property int $urutan
 * @property-read Unit $unit
 */
class Mapel extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'mapel';

    public const KOLOM = ['unit_id', 'kode', 'nama', 'nama_arab', 'kelompok', 'kkm', 'bahasa_pengantar', 'urutan'];

    protected $fillable = self::KOLOM;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kelompok' => KelompokMapel::class,
            'bahasa_pengantar' => BahasaPengantar::class,
            'kkm' => 'integer',
            'urutan' => 'integer',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
