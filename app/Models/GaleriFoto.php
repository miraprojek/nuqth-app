<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\PunyaVarianFoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Foto pendukung satu entri Galeri Pondok (thumbnail di layar detail, D-117).
 *
 * @property int $id
 * @property int $galeri_pondok_id
 * @property string|null $foto_asli
 * @property string|null $foto_besar
 * @property string|null $foto_detail
 * @property string|null $foto_kartu
 * @property string|null $foto_kartu2x
 * @property string|null $foto_mini
 * @property string|null $warna_dominan
 * @property int|null $lebar
 * @property int|null $tinggi
 * @property string|null $keterangan
 * @property int $urutan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read GaleriPondok $galeri
 */
class GaleriFoto extends Model
{
    use HasPembuat, PunyaVarianFoto, SoftDeletes;

    protected $table = 'galeri_foto';

    protected $fillable = ['galeri_pondok_id', 'foto_asli', 'foto_besar', 'foto_detail', 'foto_kartu', 'foto_kartu2x', 'foto_mini', 'warna_dominan', 'lebar', 'tinggi', 'keterangan', 'urutan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['urutan' => 'integer', 'lebar' => 'integer', 'tinggi' => 'integer'];
    }

    /** @return BelongsTo<GaleriPondok, $this> */
    public function galeri(): BelongsTo
    {
        return $this->belongsTo(GaleriPondok::class, 'galeri_pondok_id');
    }
}
