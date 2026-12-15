<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengajuan cuti pegawai → persetujuan atasan (SPEC §6.10).
 *
 * @property int $id
 * @property int $pegawai_id
 * @property int $cuti_jenis_id
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property int $hari
 * @property string $alasan
 * @property StatusDokumen $status
 * @property int|null $diajukan_oleh
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property string|null $catatan_keputusan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CutiPengajuan extends Model
{
    use HasPembuat;

    protected $table = 'cuti_pengajuan';

    protected $fillable = ['pegawai_id', 'cuti_jenis_id', 'mulai', 'selesai', 'hari', 'alasan', 'status', 'diajukan_oleh', 'diputuskan_oleh', 'diputuskan_pada', 'catatan_keputusan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date', 'hari' => 'integer', 'status' => StatusDokumen::class, 'diputuskan_pada' => 'datetime'];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withTrashed();
    }

    /** @return BelongsTo<CutiJenis, $this> */
    public function jenis(): BelongsTo
    {
        return $this->belongsTo(CutiJenis::class, 'cuti_jenis_id');
    }
}
