<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Batas belanja harian koperasi khusus seorang santri: batas pondok (null = bawaan pengaturan), batas dari wali,
 * dan PIN belanja (hanya hash).
 *
 * @property int $id
 * @property int $santri_id
 * @property int|null $batas_harian
 * @property int|null $batas_wali
 * @property int|null $batas_wali_oleh
 * @property Carbon|null $batas_wali_at
 * @property string|null $catatan
 * @property string|null $pin_hash
 * @property int $pin_gagal
 * @property Carbon|null $pin_terkunci_hingga
 * @property Carbon|null $pin_diubah_at
 * @property int|null $pin_diubah_oleh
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

    protected $hidden = ['pin_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['batas_harian' => 'integer', 'batas_wali' => 'integer', 'batas_wali_at' => 'datetime', 'pin_gagal' => 'integer', 'pin_terkunci_hingga' => 'datetime', 'pin_diubah_at' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
