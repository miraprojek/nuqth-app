<?php

namespace App\Models;

use App\Enums\StatusKehadiran;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Presensi pertemuan ekskul.
 *
 * @property int $id
 * @property int $ekskul_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property StatusKehadiran $status
 */
class EkskulPresensi extends Model
{
    use HasPembuat;

    protected $table = 'ekskul_presensi';

    protected $fillable = ['ekskul_id', 'santri_id', 'tanggal', 'status'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'status' => StatusKehadiran::class];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
