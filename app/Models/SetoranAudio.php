<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Rekaman suara bukti setoran (D-201). Satu baris aktif per setoran; diganti atau dihapus = soft delete, berkasnya tetap di disk privat.
 *
 * @property int $id
 * @property int $setoran_hafalan_id
 * @property int $unit_id
 * @property string $path
 * @property string $mime
 * @property int $ukuran
 * @property int|null $durasi_detik
 * @property string $sha256
 * @property int|null $direkam_oleh
 * @property Carbon $direkam_at
 * @property string|null $alasan_hapus
 * @property-read SetoranHafalan $setoran
 * @property-read User|null $perekam
 */
class SetoranAudio extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'setoran_audio';

    protected $fillable = ['setoran_hafalan_id', 'unit_id', 'path', 'mime', 'ukuran', 'durasi_detik', 'sha256', 'direkam_oleh', 'direkam_at', 'alasan_hapus'];

    protected $hidden = ['path', 'sha256'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['setoran_hafalan_id' => 'integer', 'unit_id' => 'integer', 'ukuran' => 'integer', 'durasi_detik' => 'integer', 'direkam_oleh' => 'integer', 'direkam_at' => 'datetime'];
    }

    /** Durasi "2:05"; null bila tidak diketahui (berkas unggahan selain WAV). */
    public function durasi(): ?string
    {
        return $this->durasi_detik === null ? null : sprintf('%d:%02d', intdiv($this->durasi_detik, 60), $this->durasi_detik % 60);
    }

    /** @return BelongsTo<SetoranHafalan, $this> */
    public function setoran(): BelongsTo
    {
        return $this->belongsTo(SetoranHafalan::class, 'setoran_hafalan_id')->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<User, $this> */
    public function perekam(): BelongsTo
    {
        return $this->belongsTo(User::class, 'direkam_oleh');
    }
}
