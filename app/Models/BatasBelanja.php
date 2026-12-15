<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Batas belanja harian koperasi khusus seorang santri (menimpa batas bawaan pengaturan).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $batas_harian
 * @property string|null $catatan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BatasBelanja extends Model
{
    use HasPembuat;

    protected $table = 'batas_belanja';

    protected $fillable = ['santri_id', 'batas_harian', 'catatan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['batas_harian' => 'integer'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
