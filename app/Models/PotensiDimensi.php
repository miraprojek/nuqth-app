<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Dimensi instrumen potensi; `deskripsi` memuat 13 kolom teks yang dipakai narasi dan laporan.
 *
 * @property int $id
 * @property int $instrumen_id
 * @property string $kode
 * @property int $urut
 * @property string $nama
 * @property string|null $nama_en
 * @property string|null $warna
 * @property string|null $ikon
 * @property array<string, mixed> $deskripsi
 * @property bool $aktif
 */
class PotensiDimensi extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'potensi_dimensi';

    protected $fillable = ['instrumen_id', 'kode', 'urut', 'nama', 'nama_en', 'warna', 'ikon', 'deskripsi', 'aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'instrumen_id' => 'integer',
            'urut' => 'integer',
            'deskripsi' => 'array',
            'aktif' => 'boolean',
        ];
    }

    /** @return BelongsTo<PotensiInstrumen, $this> */
    public function instrumen(): BelongsTo
    {
        return $this->belongsTo(PotensiInstrumen::class, 'instrumen_id')->withoutGlobalScopes(['unit']);
    }
}
