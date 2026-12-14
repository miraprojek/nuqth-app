<?php

namespace App\Models;

use App\Enums\JenisHalaqah;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat keanggotaan halaqah; baris aktif = `selesai` null.
 *
 * @property int $id
 * @property int $halaqah_id
 * @property int $santri_id
 * @property JenisHalaqah $jenis
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property-read Halaqah $halaqah
 * @property-read Santri $santri
 */
class HalaqahAnggota extends Model
{
    use HasPembuat;

    protected $table = 'halaqah_anggota';

    protected $fillable = ['halaqah_id', 'santri_id', 'jenis', 'mulai', 'selesai'];

    protected function casts(): array
    {
        return ['jenis' => JenisHalaqah::class, 'mulai' => 'date', 'selesai' => 'date'];
    }

    /** @return BelongsTo<Halaqah, $this> */
    public function halaqah(): BelongsTo
    {
        return $this->belongsTo(Halaqah::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
