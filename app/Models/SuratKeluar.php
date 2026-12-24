<?php

namespace App\Models;

use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Surat keluar. Jenis `umum` bernomor 001/KODE/BULAN_ROMAWI/TAHUN dengan kode verifikasi sendiri (D-097); jenis resmi
 * bernomor per penerbit, disahkan orang lain, dan dibekukan di `data` (Tahap 12G-2, D-224…D-227).
 *
 * @property int $id
 * @property JenisSurat $jenis_surat
 * @property string $kunci_penerbit
 * @property int|null $masa_khidmat_id
 * @property int|null $induk_id
 * @property int|null $menggantikan_id
 * @property int|null $pegawai_id
 * @property int|null $penandatangan_pegawai_id
 * @property string|null $penandatangan_nomor
 * @property array<string, mixed>|null $isi_json
 * @property int|null $koreksi_hijriah
 * @property string|null $catatan
 * @property string|null $alasan_ganti
 * @property int|null $diajukan_oleh
 * @property Carbon|null $diajukan_pada
 * @property string|null $sidik_ajuan
 * @property array<string, mixed>|null $data
 * @property int|null $dokumen_verifikasi_id
 * @property string|null $kunci_spa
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

    protected $fillable = ['nomor', 'urut', 'kode', 'tahun', 'unit_id', 'surat_template_id', 'santri_id', 'tanggal', 'tujuan', 'perihal', 'isi', 'penandatangan_nama', 'penandatangan_jabatan', 'kode_verifikasi', 'status', 'terbit_pada', 'diterbitkan_oleh', 'dibatalkan_pada', 'alasan_batal',
        'jenis_surat', 'kunci_penerbit', 'masa_khidmat_id', 'induk_id', 'menggantikan_id', 'pegawai_id', 'penandatangan_pegawai_id', 'penandatangan_nomor', 'isi_json', 'koreksi_hijriah', 'alasan_ganti', 'kunci_spa'];

    protected $attributes = ['jenis_surat' => 'umum', 'kunci_penerbit' => 'umum'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['urut' => 'integer', 'tahun' => 'integer', 'tanggal' => 'date', 'status' => StatusLayanan::class, 'terbit_pada' => 'datetime', 'dibatalkan_pada' => 'datetime',
            'jenis_surat' => JenisSurat::class, 'isi_json' => 'array', 'koreksi_hijriah' => 'integer', 'diajukan_pada' => 'datetime', 'data' => 'array'];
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

    public function resmi(): bool
    {
        return $this->jenis_surat !== JenisSurat::Umum;
    }

    public function penerbit(): string
    {
        return $this->unit->nama ?? 'Pondok';
    }

    /** @return BelongsTo<SuratKeluar, $this> */
    public function induk(): BelongsTo
    {
        return $this->belongsTo(SuratKeluar::class, 'induk_id')->withoutGlobalScope('unit');
    }

    /** @return BelongsTo<SuratKeluar, $this> */
    public function menggantikan(): BelongsTo
    {
        return $this->belongsTo(SuratKeluar::class, 'menggantikan_id')->withoutGlobalScope('unit');
    }

    /** @return BelongsTo<MasaKhidmat, $this> */
    public function masa(): BelongsTo
    {
        return $this->belongsTo(MasaKhidmat::class, 'masa_khidmat_id')->withoutGlobalScope('unit');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScope('unit')->withTrashed();
    }

    /** @return BelongsTo<DokumenVerifikasi, $this> */
    public function verifikasi(): BelongsTo
    {
        return $this->belongsTo(DokumenVerifikasi::class, 'dokumen_verifikasi_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function pengesah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterbitkan_oleh');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id')->withoutGlobalScopes();
    }
}
