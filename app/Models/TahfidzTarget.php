<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Target hafalan per santri ATAU per kelas untuk satu tahun ajaran (SPEC §6.7). Target santri
 * mengalahkan target kelas.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property int|null $santri_id
 * @property int|null $kelas_id
 * @property list<int> $juz
 * @property Carbon $mulai
 * @property Carbon $target_selesai
 * @property string|null $keterangan
 * @property-read Santri|null $santri
 * @property-read Kelas|null $kelas
 * @property-read TahunAjaran $tahunAjaran
 */
class TahfidzTarget extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tahfidz_target';

    protected $fillable = ['unit_id', 'tahun_ajaran_id', 'santri_id', 'kelas_id', 'juz', 'mulai', 'target_selesai', 'keterangan'];

    protected function casts(): array
    {
        return ['juz' => 'array', 'mulai' => 'date', 'target_selesai' => 'date'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    public function labelJuz(): string
    {
        $juz = $this->juz;
        sort($juz);

        return 'Juz '.implode(', ', $juz);
    }
}
