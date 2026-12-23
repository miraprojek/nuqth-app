<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Hasil tes IQ dari psikolog berlisensi. Angka, klasifikasi, aspek, dan rekomendasi dienkripsi dan disembunyikan dari serialisasi;
 * semuanya hanya boleh dibaca lewat Action `BukaIqEksternal` yang mencatat audit `potensi.iq.view` (D-196).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property Carbon $tanggal_tes
 * @property string $alat_tes
 * @property string|null $skala_skor
 * @property string $skor_iq_enc
 * @property string $klasifikasi
 * @property list<array{nama: string, nilai: string}>|null $aspek
 * @property string|null $rekomendasi_psikolog
 * @property string $psikolog_nama
 * @property string|null $psikolog_sipp
 * @property string|null $lembaga
 * @property string $lampiran_path
 * @property string|null $ringkasan_untuk_wali_kelas
 * @property int|null $diinput_oleh
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_at
 * @property-read Santri $santri
 * @property-read User|null $verifikator
 */
class PotensiIqEksternal extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    public const RAHASIA = ['skor_iq_enc', 'klasifikasi', 'aspek', 'rekomendasi_psikolog', 'lampiran_path'];

    protected $table = 'potensi_iq_eksternal';

    protected $fillable = ['unit_id', 'santri_id', 'tanggal_tes', 'alat_tes', 'skala_skor', 'skor_iq_enc', 'klasifikasi', 'aspek', 'rekomendasi_psikolog', 'psikolog_nama', 'psikolog_sipp', 'lembaga', 'lampiran_path', 'ringkasan_untuk_wali_kelas', 'diinput_oleh', 'diverifikasi_oleh', 'diverifikasi_at'];

    protected $hidden = self::RAHASIA;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'santri_id' => 'integer',
            'tanggal_tes' => 'date',
            'skor_iq_enc' => 'encrypted',
            'klasifikasi' => 'encrypted',
            'aspek' => 'encrypted:array',
            'rekomendasi_psikolog' => 'encrypted',
            'diinput_oleh' => 'integer',
            'diverifikasi_oleh' => 'integer',
            'diverifikasi_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id')->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }
}
