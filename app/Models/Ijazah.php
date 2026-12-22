<?php

namespace App\Models;

use App\Enums\JenisIjazah;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Ijazah pondok terbit atau arsip ijazah umum (Tahap 12D-2). `data` = isi cetak yang dibekukan.
 *
 * @property int $id
 * @property int|null $santri_id
 * @property int|null $alumni_id
 * @property int $unit_id
 * @property JenisIjazah $jenis
 * @property string $serial_no
 * @property string|null $nomor_skl
 * @property string|null $daftar_qaid
 * @property Carbon $tanggal_lulus
 * @property Carbon|null $tanggal_terbit
 * @property array<string, mixed>|null $data
 * @property int|null $alumni_berkas_id
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_pada
 * @property int|null $dokumen_verifikasi_id
 * @property-read Unit $unit
 */
class Ijazah extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ijazah';

    protected $fillable = ['santri_id', 'alumni_id', 'unit_id', 'jenis', 'serial_no', 'nomor_skl', 'daftar_qaid', 'tanggal_lulus', 'tanggal_terbit', 'data', 'alumni_berkas_id', 'diverifikasi_oleh', 'diverifikasi_pada', 'dokumen_verifikasi_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jenis' => JenisIjazah::class, 'tanggal_lulus' => 'date', 'tanggal_terbit' => 'date', 'data' => 'array', 'diverifikasi_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m): void {
            if ($m->santri_id === null && $m->alumni_id === null) {
                throw new LogicException('Pemilik (santri atau alumni) wajib diisi.');
            }
        });
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Alumni, $this> */
    public function alumni(): BelongsTo
    {
        return $this->belongsTo(Alumni::class, 'alumni_id')->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes(['unit']); // pemilik di Portal tidak bertugas di unit
    }

    /** @return BelongsTo<AlumniBerkas, $this> */
    public function berkas(): BelongsTo
    {
        return $this->belongsTo(AlumniBerkas::class, 'alumni_berkas_id');
    }

    /** @return BelongsTo<DokumenVerifikasi, $this> */
    public function verifikasi(): BelongsTo
    {
        return $this->belongsTo(DokumenVerifikasi::class, 'dokumen_verifikasi_id')->withoutGlobalScopes();
    }
}
