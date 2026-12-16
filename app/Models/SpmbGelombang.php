<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Gelombang SPMB per unit: rentang buka–tutup, kuota, biaya, jalur (kuota per jalur), dan komponen tes berbobot.
 *
 * @property int $id
 * @property int $unit_id
 * @property int|null $tahun_ajaran_id
 * @property string $nama
 * @property Carbon $buka
 * @property Carbon $tutup
 * @property Carbon|null $pengumuman_pada
 * @property int|null $kuota
 * @property int $biaya_daftar
 * @property int|null $tagihan_jenis_id
 * @property int|null $biaya_daftar_ulang
 * @property string|null $keterangan
 * @property bool $is_aktif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Unit $unit
 */
class SpmbGelombang extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'spmb_gelombang';

    protected $fillable = ['unit_id', 'tahun_ajaran_id', 'nama', 'buka', 'tutup', 'pengumuman_pada', 'kuota', 'biaya_daftar',
        'tagihan_jenis_id', 'biaya_daftar_ulang', 'keterangan', 'is_aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['buka' => 'date', 'tutup' => 'date', 'pengumuman_pada' => 'date', 'kuota' => 'integer', 'biaya_daftar' => 'integer',
            'biaya_daftar_ulang' => 'integer', 'is_aktif' => 'boolean'];
    }

    /** @param Builder<SpmbGelombang> $query */
    public function scopeTerbuka(Builder $query): void
    {
        $hari = today()->toDateString();
        $query->where('is_aktif', true)->whereDate('buka', '<=', $hari)->whereDate('tutup', '>=', $hari);
    }

    public function isTerbuka(): bool
    {
        return $this->is_aktif && today()->betweenIncluded($this->buka, $this->tutup);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    /** @return BelongsToMany<SpmbJalur, $this> */
    public function jalur(): BelongsToMany
    {
        return $this->belongsToMany(SpmbJalur::class, 'spmb_gelombang_jalur', 'spmb_gelombang_id', 'spmb_jalur_id')->withPivot('kuota');
    }

    /** @return HasMany<SpmbKomponenTes, $this> */
    public function komponen(): HasMany
    {
        return $this->hasMany(SpmbKomponenTes::class, 'spmb_gelombang_id')->orderBy('urutan');
    }

    /** @return HasMany<SpmbPendaftar, $this> */
    public function pendaftar(): HasMany
    {
        return $this->hasMany(SpmbPendaftar::class, 'spmb_gelombang_id');
    }
}
