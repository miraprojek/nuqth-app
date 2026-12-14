<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Ujian tasmi' per juz (SPEC §6.7): kelancaran, tajwid, fashahah → nilai akhir & predikat.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property int $juz
 * @property Carbon $tanggal
 * @property int|null $penguji_id
 * @property int $nilai_kelancaran
 * @property int $nilai_tajwid
 * @property int $nilai_fashahah
 * @property string $nilai_akhir
 * @property string $predikat
 * @property bool $lulus
 * @property string|null $catatan
 * @property-read Santri $santri
 * @property-read User|null $penguji
 */
class TasmiUjian extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tasmi_ujian';

    protected $fillable = ['unit_id', 'santri_id', 'juz', 'tanggal', 'penguji_id', 'nilai_kelancaran', 'nilai_tajwid', 'nilai_fashahah', 'nilai_akhir', 'predikat', 'lulus', 'catatan'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'lulus' => 'boolean'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<User, $this> */
    public function penguji(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penguji_id');
    }
}
