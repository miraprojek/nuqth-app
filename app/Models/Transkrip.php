<?php

namespace App\Models;

use App\Enums\ProgramTmi;
use App\Enums\TipeRombel;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Transkrip nilai terbit (Tahap 12D-2). `data` = isi cetak yang dibekukan; terbit ulang memakai nomor yang sama.
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property TipeRombel $jalur
 * @property ProgramTmi|null $program
 * @property int $tahun
 * @property int $urut
 * @property string $nomor
 * @property Carbon|null $tanggal_lulus
 * @property array<string, mixed> $data
 * @property int|null $dokumen_verifikasi_id
 * @property Carbon|null $diterbitkan_pada
 * @property-read Unit $unit
 */
class Transkrip extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'transkrip';

    protected $fillable = ['santri_id', 'unit_id', 'jalur', 'program', 'tahun', 'urut', 'nomor', 'tanggal_lulus', 'data', 'dokumen_verifikasi_id', 'diterbitkan_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jalur' => TipeRombel::class, 'program' => ProgramTmi::class, 'tahun' => 'integer', 'urut' => 'integer', 'tanggal_lulus' => 'date', 'data' => 'array', 'diterbitkan_pada' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes(['unit']); // pemilik di Portal tidak bertugas di unit
    }

    /** @return BelongsTo<DokumenVerifikasi, $this> */
    public function verifikasi(): BelongsTo
    {
        return $this->belongsTo(DokumenVerifikasi::class, 'dokumen_verifikasi_id')->withoutGlobalScopes();
    }
}
