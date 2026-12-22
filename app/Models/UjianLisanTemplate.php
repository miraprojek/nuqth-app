<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Template penilaian lisan: aspek, skala, predikat, dan bahasa blangko (Tahap 12C-2, D-153).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property string $bahasa
 * @property int $skala_min
 * @property int $skala_maks
 * @property list<array{kode: string, nama: string, nama_arab: string|null}> $aspek
 * @property list<array{min: float|int, nama: string, nama_arab: string|null}>|null $predikat
 * @property bool $is_aktif
 * @property-read Unit|null $unit
 */
class UjianLisanTemplate extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'ujian_lisan_template';

    protected $fillable = ['unit_id', 'nama', 'bahasa', 'skala_min', 'skala_maks', 'aspek', 'predikat', 'is_aktif'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'skala_min' => 'integer',
            'skala_maks' => 'integer',
            'aspek' => 'array',
            'predikat' => 'array',
            'is_aktif' => 'boolean',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id')->withoutGlobalScopes();
    }
}
