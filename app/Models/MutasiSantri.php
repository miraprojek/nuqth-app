<?php

namespace App\Models;

use App\Enums\JenisMutasi;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Mutasi santri: masuk, keluar, pindah unit (SPEC §6.1), dengan nomor surat.
 *
 * @property int $id
 * @property int $santri_id
 * @property JenisMutasi $jenis
 * @property Carbon $tanggal
 * @property int|null $unit_asal_id
 * @property int|null $unit_tujuan_id
 * @property string|null $sekolah_asal
 * @property string|null $sekolah_tujuan
 * @property string $alasan
 * @property string $nomor_surat
 * @property-read Santri $santri
 * @property-read Unit|null $unitAsal
 * @property-read Unit|null $unitTujuan
 */
class MutasiSantri extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'mutasi_santri';

    public const KOLOM = ['santri_id', 'jenis', 'tanggal', 'unit_asal_id', 'unit_tujuan_id', 'sekolah_asal', 'sekolah_tujuan', 'alasan', 'nomor_surat'];

    protected $fillable = self::KOLOM;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisMutasi::class,
            'tanggal' => 'date',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unitAsal(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_asal_id')->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unitTujuan(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_tujuan_id')->withTrashed();
    }
}
