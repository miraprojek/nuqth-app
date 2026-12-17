<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Enums\StatusPendaftar;
use App\Models\Concerns\HasPembuat;
use App\Support\Nik;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Pendaftar SPMB (SPEC §6.2). NIK terenkripsi + hash (pencarian) + 4 digit akhir (tampilan); tidak pernah utuh di
 * API/MCP. Akses publik ke status hanya dengan nomor + tanggal lahir.
 *
 * @property int $id
 * @property string $nomor
 * @property int $spmb_gelombang_id
 * @property int $spmb_jalur_id
 * @property int $unit_id
 * @property StatusPendaftar $status
 * @property string $nama
 * @property JenisKelamin $jk
 * @property string|null $tempat_lahir
 * @property Carbon $tanggal_lahir
 * @property string|null $nisn
 * @property string|null $nik
 * @property string|null $nik_hash
 * @property string|null $nik_akhir
 * @property string|null $asal_sekolah
 * @property string|null $alamat
 * @property string $tipe_asrama
 * @property string $wali_nama
 * @property string $wali_hubungan
 * @property string $wali_phone
 * @property string|null $wali_email
 * @property string|null $catatan_pendaftar
 * @property float|null $nilai_akhir
 * @property int|null $peringkat
 * @property string|null $catatan_panitia
 * @property Carbon|null $diverifikasi_pada
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $hasil_pada
 * @property Carbon|null $daftar_ulang_pada
 * @property int|null $santri_id
 * @property int|null $wali_id
 * @property int|null $tagihan_id
 * @property Carbon|null $setuju_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SpmbGelombang $gelombang
 * @property-read SpmbJalur $jalur
 * @property-read Unit $unit
 */
class SpmbPendaftar extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'spmb_pendaftar';

    public const TIPE_ASRAMA = ['mukim' => 'Mukim (asrama)', 'non_mukim' => 'Non-mukim (pulang-pergi)'];

    protected $fillable = ['nomor', 'spmb_gelombang_id', 'spmb_jalur_id', 'unit_id', 'status', 'nama', 'jk', 'tempat_lahir', 'tanggal_lahir',
        'nisn', 'nik', 'asal_sekolah', 'alamat', 'tipe_asrama', 'wali_nama', 'wali_hubungan', 'wali_phone', 'wali_email', 'catatan_pendaftar',
        'nilai_akhir', 'peringkat', 'catatan_panitia', 'diverifikasi_pada', 'diverifikasi_oleh', 'hasil_pada', 'daftar_ulang_pada',
        'santri_id', 'wali_id', 'tagihan_id', 'setuju_pada', 'ip_hash'];

    protected $hidden = ['nik', 'nik_hash', 'ip_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => StatusPendaftar::class, 'jk' => JenisKelamin::class, 'tanggal_lahir' => 'date', 'nik' => 'encrypted',
            'nilai_akhir' => 'float', 'peringkat' => 'integer', 'diverifikasi_pada' => 'datetime', 'hasil_pada' => 'datetime',
            'daftar_ulang_pada' => 'datetime', 'setuju_pada' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (SpmbPendaftar $p): void {
            if ($p->isDirty('nik')) {
                $p->nik_hash = Nik::hash($p->nik);
                $p->nik_akhir = $p->nik !== null ? substr($p->nik, -4) : null;
            }
        });
    }

    /** @return BelongsTo<SpmbGelombang, $this> */
    public function gelombang(): BelongsTo
    {
        return $this->belongsTo(SpmbGelombang::class, 'spmb_gelombang_id');
    }

    /** @return BelongsTo<SpmbJalur, $this> */
    public function jalur(): BelongsTo
    {
        return $this->belongsTo(SpmbJalur::class, 'spmb_jalur_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes();
    }

    /** @return HasMany<SpmbDokumen, $this> */
    public function dokumen(): HasMany
    {
        return $this->hasMany(SpmbDokumen::class, 'spmb_pendaftar_id')->orderBy('id');
    }

    /** @return HasMany<SpmbNilai, $this> */
    public function nilai(): HasMany
    {
        return $this->hasMany(SpmbNilai::class, 'spmb_pendaftar_id');
    }

    /** Cocokkan kunci akses publik (tanggal lahir). */
    public function cocokTanggalLahir(?string $tanggal): bool
    {
        return $tanggal !== null && $this->tanggal_lahir->toDateString() === Carbon::parse($tanggal)->toDateString();
    }

    public function nikSamaran(): ?string
    {
        return $this->nik_akhir === null ? null : '************'.$this->nik_akhir;
    }

    /**
     * Berkas terbaru per jenis (yang sudah diganti tidak dihitung).
     *
     * @return array<string, SpmbDokumen>
     */
    public function dokumenTerkini(): array
    {
        return $this->dokumen->sortBy('id')->keyBy('jenis')->all();
    }

    /** Tautan bukti pendaftaran bertanda tangan (bisa dibuka ulang dari halaman cek status). */
    public function urlBukti(): string
    {
        return URL::temporarySignedRoute('spmb.bukti', now()->addDays(60), ['nomor' => $this->nomor]);
    }
}
