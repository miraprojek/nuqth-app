<?php

namespace App\Models;

use App\Enums\KondisiBarang;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Eksemplar fisik berbarcode.
 *
 * @property int $id
 * @property int $perpustakaan_buku_id
 * @property string $barcode
 * @property string|null $lokasi_rak
 * @property KondisiBarang $kondisi
 * @property string $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PerpustakaanEksemplar extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'perpustakaan_eksemplar';

    protected $fillable = ['perpustakaan_buku_id', 'barcode', 'lokasi_rak', 'kondisi', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kondisi' => KondisiBarang::class];
    }

    /** @return BelongsTo<PerpustakaanBuku, $this> */
    public function buku(): BelongsTo
    {
        return $this->belongsTo(PerpustakaanBuku::class, 'perpustakaan_buku_id');
    }
}
