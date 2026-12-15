<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat penghuni kamar; baris aktif = `selesai` null (santri.kamar_id = kamar aktif).
 *
 * @property int $id
 * @property int $kamar_id
 * @property int $santri_id
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property string|null $catatan
 * @property-read Kamar $kamar
 * @property-read Santri $santri
 */
class KamarPenghuni extends Model
{
    use HasPembuat;

    protected $table = 'kamar_penghuni';

    protected $fillable = ['kamar_id', 'santri_id', 'mulai', 'selesai', 'catatan'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date'];
    }

    /** @return BelongsTo<Kamar, $this> */
    public function kamar(): BelongsTo
    {
        return $this->belongsTo(Kamar::class);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
