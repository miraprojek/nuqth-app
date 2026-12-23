<?php

namespace App\Models;

use App\Enums\Semester;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusLaporanKepribadian;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Laporan Kepribadian per santri, semester, dan unit (Tahap 12E-3). `data` diisi saat terbit dan menjadi satu-satunya sumber cetak (D-203).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property int|null $kelas_id
 * @property StatusLaporanKepribadian $status
 * @property string|null $catatan_musyrif
 * @property string|null $catatan_wali_kelas
 * @property string|null $catatan_talenta
 * @property string|null $amanah
 * @property array<string, mixed>|null $data
 * @property Carbon|null $diterbitkan_at
 * @property int|null $diterbitkan_oleh
 * @property int|null $dokumen_verifikasi_id
 * @property-read Santri $santri
 * @property-read Unit $unit
 * @property-read Kelas|null $kelas
 * @property-read TahunAjaran $tahunAjaran
 * @property-read DokumenVerifikasi|null $verifikasi
 */
class LaporanKepribadian extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    /** Isian pembina; sisanya dihitung dari data. */
    public const ISIAN = ['catatan_musyrif', 'catatan_wali_kelas', 'catatan_talenta', 'amanah'];

    protected $table = 'laporan_kepribadian';

    protected $fillable = ['unit_id', 'santri_id', 'tahun_ajaran_id', 'semester', 'kelas_id', 'status', ...self::ISIAN, 'data', 'diterbitkan_at', 'diterbitkan_oleh', 'dokumen_verifikasi_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'santri_id' => 'integer',
            'tahun_ajaran_id' => 'integer',
            'semester' => Semester::class,
            'kelas_id' => 'integer',
            'status' => StatusLaporanKepribadian::class,
            'data' => 'array',
            'diterbitkan_at' => 'datetime',
            'diterbitkan_oleh' => 'integer',
            'dokumen_verifikasi_id' => 'integer',
        ];
    }

    public function terbit(): bool
    {
        return $this->status === StatusLaporanKepribadian::Terbit;
    }

    /**
     * Laporan yang boleh dilihat dan diunduh pemiliknya: terbit dan QR-nya tidak dicabut, terbaru dulu.
     *
     * @return Builder<self>
     */
    public static function untukPortal(int $santriId): Builder
    {
        return self::query()->withoutGlobalScope('unit')->with(['unit', 'tahunAjaran', 'verifikasi'])->where('santri_id', $santriId)->where('status', StatusLaporanKepribadian::Terbit->value)
            ->whereHas('verifikasi', fn ($q) => $q->withoutGlobalScopes()->where('status', '!=', StatusDokumenVerifikasi::Dicabut->value))->orderByDesc('tahun_ajaran_id')->orderByDesc('semester');
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id')->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'tahun_ajaran_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<DokumenVerifikasi, $this> */
    public function verifikasi(): BelongsTo
    {
        return $this->belongsTo(DokumenVerifikasi::class, 'dokumen_verifikasi_id')->withoutGlobalScopes();
    }
}
