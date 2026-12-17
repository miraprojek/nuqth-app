<?php

namespace App\Models;

use App\Enums\KategoriGaleri;
use App\Enums\SlotPublik;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\PunyaVarianFoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Foto Galeri Pondok yang menyuplai Portal Publik (SPEC §6.16; D-117): slide hero, kartu unggulan, dan layar detail
 * program/fasilitas. Diganti admin tanpa menyentuh kode; penulisan lewat App\Actions\Cms.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $judul
 * @property string $judul_singkat
 * @property string|null $subjudul_singkat
 * @property string $slug
 * @property KategoriGaleri $kategori
 * @property SlotPublik $slot_publik
 * @property int $urutan
 * @property string|null $deskripsi
 * @property list<array{ikon?: string, judul?: string, teks?: string}>|null $keunggulan
 * @property int|null $spmb_jalur_id
 * @property string|null $foto_asli
 * @property string|null $foto_besar
 * @property string|null $foto_detail
 * @property string|null $foto_kartu
 * @property string|null $foto_kartu2x
 * @property string|null $foto_mini
 * @property string|null $warna_dominan
 * @property int|null $lebar
 * @property int|null $tinggi
 * @property string|null $alt_teks
 * @property bool $is_tayang
 * @property Carbon|null $terbit_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, GaleriFoto> $foto
 */
class GaleriPondok extends Model
{
    use HasPembuat, PunyaVarianFoto, SoftDeletes;

    protected $table = 'galeri_pondok';

    protected $fillable = ['unit_id', 'judul', 'judul_singkat', 'subjudul_singkat', 'slug', 'kategori', 'slot_publik', 'urutan', 'deskripsi', 'keunggulan',
        'spmb_jalur_id', 'foto_asli', 'foto_besar', 'foto_detail', 'foto_kartu', 'foto_kartu2x', 'foto_mini', 'warna_dominan', 'lebar', 'tinggi',
        'alt_teks', 'is_tayang', 'terbit_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kategori' => KategoriGaleri::class, 'slot_publik' => SlotPublik::class, 'keunggulan' => 'array', 'is_tayang' => 'boolean',
            'terbit_pada' => 'datetime', 'urutan' => 'integer', 'lebar' => 'integer', 'tinggi' => 'integer'];
    }

    /**
     * Hanya yang tayang di publik.
     *
     * @param  Builder<self>  $query
     */
    public function scopeTayang(Builder $query): void
    {
        $query->where('is_tayang', true)->where(fn (Builder $q) => $q->whereNull('terbit_pada')->orWhere('terbit_pada', '<=', now()));
    }

    /** @return HasMany<GaleriFoto, $this> */
    public function foto(): HasMany
    {
        return $this->hasMany(GaleriFoto::class)->orderBy('urutan')->orderBy('id');
    }

    /** @return BelongsTo<SpmbJalur, $this> */
    public function jalur(): BelongsTo
    {
        return $this->belongsTo(SpmbJalur::class, 'spmb_jalur_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
