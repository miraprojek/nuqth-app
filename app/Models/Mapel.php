<?php

namespace App\Models;

use App\Enums\BahasaPengantar;
use App\Enums\KelompokMapel;
use App\Enums\Kesukaran;
use App\Enums\RumpunMapel;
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
 * @property string|null $nama_inggris
 * @property KelompokMapel $kelompok
 * @property RumpunMapel $rumpun
 * @property bool $is_kokurikuler
 * @property int|null $bidang_studi_id
 * @property int|null $bobot_sks
 * @property int $kkm
 * @property BahasaPengantar $bahasa_pengantar
 * @property int $urutan
 * @property Kesukaran|null $kesukaran kosong = sedang (penyusun jadwal ujian, Tahap 12C-2)
 * @property bool $non_tulis tidak pernah diujikan tulis
 * @property-read Unit $unit
 * @property-read BidangStudi|null $bidangStudi
 */
class Mapel extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'mapel';

    public const KOLOM = ['unit_id', 'kode', 'nama', 'nama_arab', 'kelompok', 'rumpun', 'is_kokurikuler', 'bidang_studi_id', 'bobot_sks', 'kkm', 'bahasa_pengantar', 'urutan', 'kesukaran', 'non_tulis'];

    protected $fillable = [...self::KOLOM, 'nama_inggris'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kelompok' => KelompokMapel::class,
            'bahasa_pengantar' => BahasaPengantar::class,
            'rumpun' => RumpunMapel::class,
            'is_kokurikuler' => 'boolean',
            'bobot_sks' => 'integer',
            'kkm' => 'integer',
            'urutan' => 'integer',
            'kesukaran' => Kesukaran::class,
            'non_tulis' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Rumpun mengikuti unit & kelompok bila tidak disebut (kode & data lama tetap jalan, D-135).
        static::creating(function (Mapel $mapel): void {
            $mapel->rumpun ??= RumpunMapel::bawaan(
                Unit::query()->withoutGlobalScopes()->find($mapel->unit_id)?->jenjang,
                $mapel->kelompok,
                $mapel->nama,
            );
            $mapel->is_kokurikuler ??= false;
        });
    }

    /** @return BelongsTo<BidangStudi, $this> */
    public function bidangStudi(): BelongsTo
    {
        return $this->belongsTo(BidangStudi::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
