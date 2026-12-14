<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Keanggotaan ekskul per tahun ajaran, beserta nilai A–D per semester (masuk rapor).
 *
 * @property int $id
 * @property int $ekskul_id
 * @property int $santri_id
 * @property int $tahun_ajaran_id
 * @property string $peran
 * @property string|null $nilai_ganjil
 * @property string|null $nilai_genap
 * @property string|null $deskripsi
 * @property Carbon|null $keluar_pada
 * @property-read Ekskul $ekskul
 * @property-read Santri $santri
 */
class EkskulAnggota extends Model
{
    use HasPembuat;

    protected $table = 'ekskul_anggota';

    protected $fillable = ['ekskul_id', 'santri_id', 'tahun_ajaran_id', 'peran', 'nilai_ganjil', 'nilai_genap', 'deskripsi', 'keluar_pada'];

    public const PERAN = ['anggota' => 'Anggota', 'ketua' => 'Ketua', 'wakil' => 'Wakil ketua', 'sekretaris' => 'Sekretaris', 'bendahara' => 'Bendahara'];

    public const NILAI = ['A' => 'A — Sangat baik', 'B' => 'B — Baik', 'C' => 'C — Cukup', 'D' => 'D — Perlu bimbingan'];

    protected function casts(): array
    {
        return ['keluar_pada' => 'date'];
    }

    /** @return BelongsTo<Ekskul, $this> */
    public function ekskul(): BelongsTo
    {
        return $this->belongsTo(Ekskul::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
