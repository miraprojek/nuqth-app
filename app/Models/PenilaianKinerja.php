<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Penilaian Kinerja Guru/Kepala (PKG/PKKS, modul ⚙ pkg).
 *
 * @property int $id
 * @property int $pegawai_id
 * @property string $jenis
 * @property int $tahun
 * @property array<string, int> $kompetensi
 * @property string $nilai
 * @property string $predikat
 * @property string|null $catatan
 * @property int|null $penilai_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PenilaianKinerja extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'penilaian_kinerja';

    protected $fillable = ['pegawai_id', 'jenis', 'tahun', 'kompetensi', 'nilai', 'predikat', 'catatan', 'penilai_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kompetensi' => 'array', 'tahun' => 'integer'];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    /** @return BelongsTo<User, $this> */
    public function penilai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penilai_id');
    }
}
