<?php

namespace App\Models;

use App\Enums\ModeLaporan;
use App\Enums\PrioritasKerusakan;
use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Laporan kerusakan sarpras (scan QR ruang, mode biasa/rahasia/anonim).
 *
 * @property int $id
 * @property string $nomor
 * @property int $ruang_id
 * @property int|null $inventaris_id
 * @property ModeLaporan $mode
 * @property string|null $pelapor_nama
 * @property string|null $pelapor_kontak
 * @property int|null $pelapor_user_id
 * @property string $judul
 * @property string $uraian
 * @property string|null $foto
 * @property PrioritasKerusakan $prioritas
 * @property StatusLayanan $status
 * @property int|null $ditugaskan_ke
 * @property Carbon|null $ditugaskan_pada
 * @property Carbon|null $target_selesai
 * @property string|null $catatan_penyelesaian
 * @property int|null $biaya
 * @property Carbon|null $selesai_pada
 * @property string $sumber
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LaporanKerusakan extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'laporan_kerusakan';

    protected $fillable = ['nomor', 'ruang_id', 'inventaris_id', 'mode', 'pelapor_nama', 'pelapor_kontak', 'pelapor_user_id', 'judul', 'uraian', 'foto', 'prioritas', 'status', 'ditugaskan_ke', 'ditugaskan_pada', 'target_selesai', 'catatan_penyelesaian', 'biaya', 'selesai_pada', 'sumber'];

    protected $hidden = ['pelapor_nama', 'pelapor_kontak'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mode' => ModeLaporan::class, 'pelapor_nama' => 'encrypted', 'pelapor_kontak' => 'encrypted', 'prioritas' => PrioritasKerusakan::class, 'status' => StatusLayanan::class, 'ditugaskan_pada' => 'datetime', 'target_selesai' => 'date', 'biaya' => 'integer', 'selesai_pada' => 'datetime'];
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'ruang_id');
    }

    /** @return BelongsTo<Inventaris, $this> */
    public function inventaris(): BelongsTo
    {
        return $this->belongsTo(Inventaris::class, 'inventaris_id');
    }

    /** @return BelongsTo<User, $this> */
    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditugaskan_ke');
    }
}
