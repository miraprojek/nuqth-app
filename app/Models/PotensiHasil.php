<?php

namespace App\Models;

use App\Enums\RespondenPotensi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use App\Support\Akademik\AnggotaRombel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hasil skor satu lembar selesai, beserta narasi yang dibekukan dan QR verifikasinya.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $lembar_id
 * @property int $sesi_id
 * @property int $santri_id
 * @property int|null $kelas_id
 * @property int $instrumen_id
 * @property string $jenis_analisis
 * @property RespondenPotensi $responden
 * @property array<string, mixed> $skor
 * @property array<string, mixed> $maks
 * @property array<string, mixed> $persen
 * @property array<string, mixed> $kategori
 * @property array<string, mixed>|null $rerata
 * @property float|null $skor_total
 * @property float|null $persentil
 * @property list<string> $dominan
 * @property string|null $dasar_dominan
 * @property list<string> $urutan
 * @property string|null $gaya_belajar
 * @property list<string> $flag_kualitas
 * @property array<string, mixed> $narasi
 * @property string|null $label_profil
 * @property int|null $dokumen_verifikasi_id
 * @property int $versi_mesin
 * @property Carbon $dihitung_at waktu tes selesai; hitung ulang tidak mengubahnya supaya urutan "terbaru" tetap benar
 */
class PotensiHasil extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_hasil';

    protected $fillable = ['unit_id', 'lembar_id', 'sesi_id', 'santri_id', 'kelas_id', 'instrumen_id', 'jenis_analisis', 'responden', 'skor', 'maks', 'persen', 'kategori', 'rerata', 'skor_total', 'persentil', 'dominan', 'dasar_dominan', 'urutan', 'gaya_belajar', 'flag_kualitas', 'narasi', 'label_profil', 'dokumen_verifikasi_id', 'versi_mesin', 'dihitung_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'lembar_id' => 'integer',
            'sesi_id' => 'integer',
            'santri_id' => 'integer',
            'kelas_id' => 'integer',
            'instrumen_id' => 'integer',
            'responden' => RespondenPotensi::class,
            'skor' => 'array',
            'maks' => 'array',
            'persen' => 'array',
            'kategori' => 'array',
            'rerata' => 'array',
            'skor_total' => 'float',
            'persentil' => 'float',
            'dominan' => 'array',
            'urutan' => 'array',
            'flag_kualitas' => 'array',
            'narasi' => 'array',
            'dokumen_verifikasi_id' => 'integer',
            'versi_mesin' => 'integer',
            'dihitung_at' => 'datetime',
        ];
    }

    /**
     * Hasil milik rombel ini: dibekukan saat tes, atau santrinya anggota rombel itu (rombel kedua ikut terhitung).
     *
     * @param  Builder<PotensiHasil>  $query
     * @param  list<int>  $kelasIds
     */
    public function scopeRombel(Builder $query, array $kelasIds): void
    {
        $query->where(fn (Builder $q) => $q->whereIn('potensi_hasil.kelas_id', $kelasIds)
            ->orWhereIn('potensi_hasil.santri_id', AnggotaRombel::saring(DB::table('santri'), $kelasIds)->select('santri.id')));
    }

    /**
     * Hasil angket yang diisi santri sendiri (bahan dasbor, laporan, dan kelompok).
     *
     * @param  Builder<PotensiHasil>  $query
     */
    public function scopeDiri(Builder $query, string $jenis = 'KM'): void
    {
        $query->where('potensi_hasil.jenis_analisis', $jenis)->where('potensi_hasil.responden', RespondenPotensi::Santri->value);
    }

    /** @return BelongsTo<PotensiLembar, $this> */
    public function lembar(): BelongsTo
    {
        return $this->belongsTo(PotensiLembar::class, 'lembar_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<PotensiSesi, $this> */
    public function sesi(): BelongsTo
    {
        return $this->belongsTo(PotensiSesi::class, 'sesi_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id')->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<PotensiInstrumen, $this> */
    public function instrumen(): BelongsTo
    {
        return $this->belongsTo(PotensiInstrumen::class, 'instrumen_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<DokumenVerifikasi, $this> */
    public function verifikasi(): BelongsTo
    {
        return $this->belongsTo(DokumenVerifikasi::class, 'dokumen_verifikasi_id')->withoutGlobalScopes();
    }
}
