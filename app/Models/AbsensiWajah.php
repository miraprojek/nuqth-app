<?php

namespace App\Models;

use App\Enums\JenisOrang;
use App\Enums\StatusPersetujuanAbsen;
use App\Enums\TujuanAbsenWajah;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\MilikOrang;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Satu absen dengan wajah (mandiri di HP atau di kiosk) beserta lokasi & hasil deteksi fake GPS (SPEC §7.3).
 * Di luar geofence / curiga → status `menunggu` (antrean persetujuan admin/mudir).
 *
 * @property int $id
 * @property JenisOrang $person_type
 * @property int $person_id
 * @property int|null $unit_id
 * @property int|null $perangkat_id
 * @property Carbon $waktu
 * @property TujuanAbsenWajah $tujuan
 * @property string|null $lat
 * @property string|null $lng
 * @property int|null $akurasi_m
 * @property bool|null $di_geofence
 * @property string|null $nama_geofence
 * @property int|null $jarak_m
 * @property string|null $skor_kemiripan
 * @property bool $flag_fakegps
 * @property list<string>|null $alasan_fakegps
 * @property string|null $foto_bukti
 * @property string|null $keterangan
 * @property StatusPersetujuanAbsen $status_persetujuan
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property string|null $alasan_tolak
 * @property int|null $absensi_pegawai_id
 * @property string $kanal
 * @property-read PerangkatAbsen|null $perangkat
 * @property-read User|null $pemutus
 */
class AbsensiWajah extends Model
{
    use HasPembuat, MilikOrang, SoftDeletes, TerikatUnit;

    protected $table = 'absensi_wajah';

    protected $fillable = [
        'person_type', 'person_id', 'unit_id', 'perangkat_id', 'waktu', 'tujuan', 'lat', 'lng', 'akurasi_m',
        'di_geofence', 'nama_geofence', 'jarak_m', 'skor_kemiripan', 'flag_fakegps', 'alasan_fakegps', 'foto_bukti',
        'keterangan', 'status_persetujuan', 'diputuskan_oleh', 'diputuskan_pada', 'alasan_tolak', 'absensi_pegawai_id', 'kanal',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'person_type' => JenisOrang::class,
            'waktu' => 'datetime',
            'tujuan' => TujuanAbsenWajah::class,
            'di_geofence' => 'boolean',
            'flag_fakegps' => 'boolean',
            'alasan_fakegps' => 'array',
            'status_persetujuan' => StatusPersetujuanAbsen::class,
            'diputuskan_pada' => 'datetime',
            'akurasi_m' => 'integer',
            'jarak_m' => 'integer',
        ];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    protected static function awalanOrang(): string
    {
        return 'person';
    }

    /** @return BelongsTo<PerangkatAbsen, $this> */
    public function perangkat(): BelongsTo
    {
        return $this->belongsTo(PerangkatAbsen::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }

    public function urlPeta(): ?string
    {
        return $this->lat === null || $this->lng === null ? null
            : 'https://www.openstreetmap.org/?mlat='.$this->lat.'&mlon='.$this->lng.'#map=17/'.$this->lat.'/'.$this->lng;
    }
}
