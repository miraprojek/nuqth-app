<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat level BTQ santri; baris aktif = `selesai` null.
 *
 * @property int $id
 * @property int $santri_id
 * @property int $btq_level_id
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property int|null $nilai_kenaikan
 * @property int|null $penguji_id
 * @property string|null $catatan
 * @property-read Santri $santri
 * @property-read BtqLevel $level
 */
class BtqSantri extends Model
{
    use HasPembuat;

    protected $table = 'btq_santri';

    protected $fillable = ['santri_id', 'btq_level_id', 'mulai', 'selesai', 'nilai_kenaikan', 'penguji_id', 'catatan'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<BtqLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(BtqLevel::class, 'btq_level_id')->withoutGlobalScopes(['unit', 'kelas']);
    }
}
