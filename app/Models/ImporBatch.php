<?php

namespace App\Models;

use App\Enums\JenisImpor;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat Pusat Impor Data (SPEC §6.1). Ringkasan galat tidak memuat NIK/HP utuh.
 *
 * @property int $id
 * @property JenisImpor $jenis
 * @property string $nama_berkas
 * @property int|null $unit_id
 * @property int $jumlah_baris
 * @property int $jumlah_berhasil
 * @property int $jumlah_dilewati
 * @property int $jumlah_galat
 * @property array<string, mixed>|null $ringkasan
 * @property int|null $created_by
 * @property-read Unit|null $unit
 * @property-read User|null $pembuat
 */
class ImporBatch extends Model
{
    use HasPembuat;

    protected $table = 'impor_batch';

    protected $fillable = ['jenis', 'nama_berkas', 'unit_id', 'jumlah_baris', 'jumlah_berhasil', 'jumlah_dilewati', 'jumlah_galat', 'ringkasan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisImpor::class,
            'ringkasan' => 'array',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
