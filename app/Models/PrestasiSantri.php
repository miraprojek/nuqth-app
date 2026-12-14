<?php

namespace App\Models;

use App\Enums\BidangPrestasi;
use App\Enums\TingkatPrestasi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Prestasi santri (SPEC §6.7 Rekap Prestasi, poin plus BK). Dibatalkan dengan alasan, tidak dihapus.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property int $santri_id
 * @property int|null $pelanggaran_kategori_id
 * @property string $judul
 * @property BidangPrestasi $bidang
 * @property TingkatPrestasi $tingkat
 * @property string|null $peringkat
 * @property string|null $penyelenggara
 * @property Carbon $tanggal
 * @property int $poin
 * @property string $status
 * @property string|null $alasan_batal
 * @property-read Santri $santri
 */
class PrestasiSantri extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'prestasi_santri';

    protected $fillable = ['unit_id', 'tahun_ajaran_id', 'santri_id', 'pelanggaran_kategori_id', 'judul', 'bidang', 'tingkat', 'peringkat', 'penyelenggara', 'tanggal', 'poin', 'status', 'alasan_batal'];

    protected function casts(): array
    {
        return ['bidang' => BidangPrestasi::class, 'tingkat' => TingkatPrestasi::class, 'tanggal' => 'date', 'poin' => 'integer'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
