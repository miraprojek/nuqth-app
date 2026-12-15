<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Catatan pelanggaran santri (SPEC §6.7). Tidak dihapus; dibatalkan dengan alasan (status `batal`).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property int $santri_id
 * @property int $pelanggaran_kategori_id
 * @property Carbon $waktu
 * @property int $poin
 * @property string|null $uraian
 * @property string|null $lokasi
 * @property string $sumber
 * @property string $status
 * @property string|null $alasan_batal
 * @property int|null $pelapor_id
 * @property-read Santri $santri
 * @property-read KategoriPoin $kategori
 * @property-read User|null $pelapor
 */
class Pelanggaran extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'pelanggaran';

    protected $fillable = ['unit_id', 'tahun_ajaran_id', 'santri_id', 'pelanggaran_kategori_id', 'waktu', 'poin', 'uraian', 'lokasi', 'sumber', 'status', 'alasan_batal', 'pelapor_id'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'poin' => 'integer'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<KategoriPoin, $this> */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriPoin::class, 'pelanggaran_kategori_id')->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelapor_id');
    }
}
