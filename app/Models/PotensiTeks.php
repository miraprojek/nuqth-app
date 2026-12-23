<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Teks master potensi: konsep, saran, template narasi, arketipe, dan label catatan kualitas. Baris ber-unit menimpa bawaan.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $jenis_analisis
 * @property string $kategori
 * @property string $kunci
 * @property int $urut
 * @property string|null $judul
 * @property string $isi
 * @property array<string, mixed>|null $data
 * @property bool $aktif
 */
class PotensiTeks extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_teks';

    protected $fillable = ['unit_id', 'jenis_analisis', 'kategori', 'kunci', 'urut', 'judul', 'isi', 'data', 'aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'urut' => 'integer',
            'data' => 'array',
            'aktif' => 'boolean',
        ];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true; // baris tanpa unit = bawaan untuk semua lembaga
    }

    /**
     * Teks aktif satu kategori untuk satu unit: bawaan, ditimpa salinan unit dengan kunci yang sama.
     *
     * @return Collection<string, PotensiTeks>
     */
    public static function untuk(?int $unitId, string $kategori, string $jenis = 'KM'): Collection
    {
        return self::query()->withoutGlobalScope('unit')
            ->where('jenis_analisis', $jenis)->where('kategori', $kategori)
            ->where(fn ($q) => $q->whereNull('unit_id')->when($unitId !== null, fn ($w) => $w->orWhere('unit_id', $unitId)))
            ->orderByRaw('unit_id is not null')->get()
            ->keyBy('kunci')->filter(fn (PotensiTeks $t): bool => $t->aktif)->sortBy('urut');
    }
}
