<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Surat keluar bernomor otomatis 001/KODE/BULAN_ROMAWI/TAHUN dan berkode verifikasi QR (D-097).
 *
 * @property int $id
 * @property string|null $nomor
 * @property int|null $urut
 * @property string $kode
 * @property int|null $tahun
 * @property int|null $unit_id
 * @property int|null $surat_template_id
 * @property int|null $santri_id
 * @property Carbon $tanggal
 * @property string $tujuan
 * @property string $perihal
 * @property string $isi
 * @property string|null $penandatangan_nama
 * @property string|null $penandatangan_jabatan
 * @property string|null $kode_verifikasi
 * @property StatusLayanan $status
 * @property Carbon|null $terbit_pada
 * @property int|null $diterbitkan_oleh
 * @property Carbon|null $dibatalkan_pada
 * @property string|null $alasan_batal
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SuratKeluar extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'surat_keluar';

    protected $fillable = ['nomor', 'urut', 'kode', 'tahun', 'unit_id', 'surat_template_id', 'santri_id', 'tanggal', 'tujuan', 'perihal', 'isi', 'penandatangan_nama', 'penandatangan_jabatan', 'kode_verifikasi', 'status', 'terbit_pada', 'diterbitkan_oleh', 'dibatalkan_pada', 'alasan_batal'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['urut' => 'integer', 'tahun' => 'integer', 'tanggal' => 'date', 'status' => StatusLayanan::class, 'terbit_pada' => 'datetime', 'dibatalkan_pada' => 'datetime'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<SuratTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SuratTemplate::class, 'surat_template_id');
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
