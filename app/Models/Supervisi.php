<?php

namespace App\Models;

use App\Enums\StatusSupervisi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Jadwal & hasil supervisi akademik seorang ustadz (SPEC §6.8).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int $pegawai_id
 * @property int $supervisi_instrumen_id
 * @property int|null $supervisor_id
 * @property int|null $kelas_id
 * @property int|null $mapel_kelas_id
 * @property Carbon $tanggal
 * @property StatusSupervisi $status
 * @property array<string, int>|null $skor
 * @property string|null $nilai
 * @property string|null $catatan
 * @property string|null $tindak_lanjut
 * @property Carbon|null $selesai_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Supervisi extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'supervisi';

    protected $fillable = ['unit_id', 'pegawai_id', 'supervisi_instrumen_id', 'supervisor_id', 'kelas_id', 'mapel_kelas_id', 'tanggal', 'status', 'skor', 'nilai', 'catatan', 'tindak_lanjut', 'selesai_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'status' => StatusSupervisi::class, 'skor' => 'array', 'selesai_pada' => 'datetime'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    /** @return BelongsTo<SupervisiInstrumen, $this> */
    public function instrumen(): BelongsTo
    {
        return $this->belongsTo(SupervisiInstrumen::class, 'supervisi_instrumen_id');
    }

    /** @return BelongsTo<User, $this> */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }
}
