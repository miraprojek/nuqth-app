<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Judul buku katalog (cetak dan/atau digital PDF).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int|null $perpustakaan_kategori_id
 * @property string $judul
 * @property string|null $pengarang
 * @property string|null $penerbit
 * @property int|null $tahun_terbit
 * @property string|null $isbn
 * @property string $bahasa
 * @property string|null $sinopsis
 * @property string|null $berkas_digital
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PerpustakaanBuku extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'perpustakaan_buku';

    protected $fillable = ['unit_id', 'perpustakaan_kategori_id', 'judul', 'pengarang', 'penerbit', 'tahun_terbit', 'isbn', 'bahasa', 'sinopsis', 'berkas_digital'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tahun_terbit' => 'integer'];
    }

    /** @return BelongsTo<PerpustakaanKategori, $this> */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(PerpustakaanKategori::class, 'perpustakaan_kategori_id');
    }

    /** @return HasMany<PerpustakaanEksemplar, $this> */
    public function eksemplar(): HasMany
    {
        return $this->hasMany(PerpustakaanEksemplar::class, 'perpustakaan_buku_id');
    }
}
