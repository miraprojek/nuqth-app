<?php

namespace App\Models;

use App\Enums\JenisKejadianAsrama;
use App\Enums\TingkatPelanggaran;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Catatan kejadian asrama (SPEC §6.7); dapat diteruskan menjadi kasus BK.
 *
 * @property int $id
 * @property int $asrama_gedung_id
 * @property int|null $kamar_id
 * @property Carbon $waktu
 * @property JenisKejadianAsrama $jenis
 * @property TingkatPelanggaran $tingkat
 * @property string $judul
 * @property string $uraian
 * @property list<int>|null $santri_ids
 * @property string|null $tindakan
 * @property string $status
 * @property int|null $kasus_bk_id
 * @property int|null $pelapor_id
 * @property-read AsramaGedung $gedung
 * @property-read Kamar|null $kamar
 * @property-read User|null $pelapor
 */
class KejadianAsrama extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'kejadian_asrama';

    protected $fillable = ['asrama_gedung_id', 'kamar_id', 'waktu', 'jenis', 'tingkat', 'judul', 'uraian', 'santri_ids', 'tindakan', 'status', 'kasus_bk_id', 'pelapor_id'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'jenis' => JenisKejadianAsrama::class, 'tingkat' => TingkatPelanggaran::class, 'santri_ids' => 'array'];
    }

    /** @return BelongsTo<AsramaGedung, $this> */
    public function gedung(): BelongsTo
    {
        return $this->belongsTo(AsramaGedung::class, 'asrama_gedung_id')->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Kamar, $this> */
    public function kamar(): BelongsTo
    {
        return $this->belongsTo(Kamar::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelapor_id');
    }
}
