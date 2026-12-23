<?php

namespace App\Models;

use App\Enums\Semester;
use App\Enums\StatusProfilPotensi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Profil Potensi Santri terpadu per semester (§B7). `ringkasan` tidak pernah memuat angka atau klasifikasi IQ.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property int|null $hasil_km_id
 * @property int|null $hasil_eq_id
 * @property int|null $hasil_sq_id
 * @property int|null $hasil_penalaran_id
 * @property int|null $iq_eksternal_id
 * @property array<string, mixed> $ringkasan
 * @property array<string, mixed> $narasi_terpadu
 * @property StatusProfilPotensi $status
 * @property int|null $disetujui_oleh
 * @property Carbon|null $disetujui_at
 * @property int|null $dokumen_verifikasi_id
 * @property-read Santri $santri
 * @property-read Unit $unit
 * @property-read TahunAjaran $tahunAjaran
 * @property-read User|null $penyetuju
 * @property-read DokumenVerifikasi|null $verifikasi
 */
class PotensiProfil extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_profil';

    protected $fillable = ['unit_id', 'santri_id', 'tahun_ajaran_id', 'semester', 'hasil_km_id', 'hasil_eq_id', 'hasil_sq_id', 'hasil_penalaran_id', 'iq_eksternal_id', 'ringkasan', 'narasi_terpadu', 'status', 'disetujui_oleh', 'disetujui_at', 'dokumen_verifikasi_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'santri_id' => 'integer',
            'tahun_ajaran_id' => 'integer',
            'semester' => Semester::class,
            'hasil_km_id' => 'integer',
            'hasil_eq_id' => 'integer',
            'hasil_sq_id' => 'integer',
            'hasil_penalaran_id' => 'integer',
            'iq_eksternal_id' => 'integer',
            'ringkasan' => 'array',
            'narasi_terpadu' => 'array',
            'status' => StatusProfilPotensi::class,
            'disetujui_oleh' => 'integer',
            'disetujui_at' => 'datetime',
            'dokumen_verifikasi_id' => 'integer',
        ];
    }

    public function disetujui(): bool
    {
        return $this->status === StatusProfilPotensi::DisetujuiBk;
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

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'tahun_ajaran_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    /** @return BelongsTo<DokumenVerifikasi, $this> */
    public function verifikasi(): BelongsTo
    {
        return $this->belongsTo(DokumenVerifikasi::class, 'dokumen_verifikasi_id')->withoutGlobalScopes();
    }
}
