<?php

namespace App\Models;

use App\Enums\Semester;
use App\Enums\StatusPenilaian;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Status nilai satu mapel-kelas per semester. Final = semua nilai terkunci (SPEC §6.6).
 *
 * @property int $id
 * @property int $mapel_kelas_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property StatusPenilaian $status
 * @property int|null $kkm
 * @property array<string, mixed>|null $bobot
 * @property array{bobot: array<string, int>, pemetaan: array<string, list<string>>}|null $khs
 * @property int|null $difinalkan_oleh
 * @property Carbon|null $difinalkan_pada
 * @property string|null $alasan_buka
 * @property-read MapelKelas $mapelKelas
 * @property-read User|null $pemfinal
 */
class Penilaian extends Model
{
    use HasPembuat;

    protected $table = 'penilaian';

    protected $fillable = ['mapel_kelas_id', 'tahun_ajaran_id', 'semester', 'status', 'kkm', 'bobot', 'khs', 'difinalkan_oleh', 'difinalkan_pada', 'alasan_buka'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'status' => StatusPenilaian::class,
            'kkm' => 'integer',
            'bobot' => 'array',
            'khs' => 'array',
            'difinalkan_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<MapelKelas, $this> */
    public function mapelKelas(): BelongsTo
    {
        return $this->belongsTo(MapelKelas::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function pemfinal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'difinalkan_oleh');
    }

    public function isFinal(): bool
    {
        return $this->status === StatusPenilaian::Final;
    }
}
