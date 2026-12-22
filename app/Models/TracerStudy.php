<?php

namespace App\Models;

use App\Enums\KegiatanAlumni;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Riwayat kegiatan alumni (kuliah, kerja, …), boleh lebih dari satu baris (Tahap 12D-2).
 *
 * @property int $id
 * @property int $alumni_id
 * @property KegiatanAlumni $kegiatan
 * @property string $instansi
 * @property string|null $bidang
 * @property string|null $kota
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property string $sumber
 */
class TracerStudy extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'tracer_study';

    protected $fillable = ['alumni_id', 'kegiatan', 'instansi', 'bidang', 'kota', 'mulai', 'selesai', 'sumber'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kegiatan' => KegiatanAlumni::class, 'mulai' => 'date', 'selesai' => 'date'];
    }

    /** @return BelongsTo<Alumni, $this> */
    public function alumni(): BelongsTo
    {
        return $this->belongsTo(Alumni::class, 'alumni_id')->withTrashed();
    }
}
