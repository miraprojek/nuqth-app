<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Portofolio pegawai: pelatihan, karya, prestasi, sertifikat (SPEC §6.8).
 *
 * @property int $id
 * @property int $pegawai_id
 * @property string $jenis
 * @property string $judul
 * @property Carbon|null $tanggal
 * @property string|null $penyelenggara
 * @property string|null $berkas
 * @property string|null $keterangan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PortofolioPegawai extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'portofolio_pegawai';

    protected $fillable = ['pegawai_id', 'jenis', 'judul', 'tanggal', 'penyelenggara', 'berkas', 'keterangan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }
}
