<?php

namespace App\Models;

use App\Enums\StatusBerita;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\PunyaVarianFoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Berita website publik (SPEC §6.16). Isi HTML disanitasi oleh Action SimpanBerita.
 *
 * @property int $id
 * @property string $judul
 * @property string $slug
 * @property string|null $ringkasan
 * @property string $isi
 * @property string|null $foto_asli
 * @property string|null $foto_besar
 * @property string|null $foto_detail
 * @property string|null $foto_kartu
 * @property string|null $foto_kartu2x
 * @property string|null $foto_mini
 * @property string|null $warna_dominan
 * @property int|null $lebar
 * @property int|null $tinggi
 * @property StatusBerita $status
 * @property Carbon|null $terbit_pada
 * @property int|null $penulis_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $penulis
 */
class Berita extends Model
{
    use HasPembuat, PunyaVarianFoto, SoftDeletes;

    protected $table = 'berita';

    protected $fillable = ['judul', 'slug', 'ringkasan', 'isi', 'foto_asli', 'foto_besar', 'foto_detail', 'foto_kartu', 'foto_kartu2x', 'foto_mini', 'warna_dominan',
        'lebar', 'tinggi', 'status', 'terbit_pada', 'penulis_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusBerita::class, 'terbit_pada' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeTerbit(Builder $query): void
    {
        $query->where('status', StatusBerita::Terbit->value)->where('terbit_pada', '<=', now());
    }

    /** @return BelongsTo<User, $this> */
    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penulis_id');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
