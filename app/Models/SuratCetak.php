<?php

namespace App\Models;

use App\Enums\StatusCetak;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Permintaan cetak massal surat resmi. Unduhannya memeriksa ulang tiap surat, jadi tidak memakai global scope unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property list<int> $surat_ids
 * @property StatusCetak $status
 * @property int $jumlah
 * @property int|null $durasi_ms
 * @property string|null $path
 * @property string|null $galat
 * @property Carbon|null $mulai_pada
 * @property Carbon|null $selesai_pada
 * @property int|null $created_by
 */
class SuratCetak extends Model
{
    use HasPembuat;

    protected $table = 'surat_cetak';

    protected $fillable = ['unit_id', 'surat_ids', 'status', 'jumlah', 'durasi_ms', 'path', 'galat', 'mulai_pada', 'selesai_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['surat_ids' => 'array', 'status' => StatusCetak::class, 'jumlah' => 'integer', 'durasi_ms' => 'integer', 'mulai_pada' => 'datetime', 'selesai_pada' => 'datetime'];
    }
}
