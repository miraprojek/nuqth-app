<?php

namespace App\Models;

use App\Enums\StatusAdministrasi;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Butir checklist administrasi (perangkat ajar) seorang ustadz per semester (SPEC §6.8).
 *
 * @property int $id
 * @property int $pegawai_id
 * @property int $tahun_ajaran_id
 * @property int $semester
 * @property string $butir
 * @property StatusAdministrasi $status
 * @property string|null $berkas
 * @property string|null $tautan
 * @property string|null $catatan
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AdministrasiUstadz extends Model
{
    use HasPembuat;

    protected $table = 'administrasi_ustadz';

    protected $fillable = ['pegawai_id', 'tahun_ajaran_id', 'semester', 'butir', 'status', 'berkas', 'tautan', 'catatan', 'diverifikasi_oleh', 'diverifikasi_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusAdministrasi::class, 'diverifikasi_pada' => 'datetime', 'semester' => 'integer'];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    /** @return BelongsTo<User, $this> */
    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'tahun_ajaran_id');
    }
}
