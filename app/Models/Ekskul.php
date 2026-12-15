<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ekstrakurikuler (SPEC §6.7 Kesiswaan). unit_id null = lintas unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property string $bidang
 * @property int|null $pembina_id
 * @property string|null $jadwal
 * @property string|null $tempat
 * @property int $kapasitas
 * @property bool $is_aktif
 * @property-read Pegawai|null $pembina
 */
class Ekskul extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ekskul';

    public const KOLOM = ['unit_id', 'nama', 'bidang', 'pembina_id', 'jadwal', 'tempat', 'kapasitas', 'is_aktif'];

    protected $fillable = self::KOLOM;

    public const BIDANG = [
        'olahraga' => 'Olahraga', 'seni' => 'Seni & budaya', 'bahasa' => 'Bahasa', 'keagamaan' => 'Keagamaan',
        'sains' => 'Sains', 'teknologi' => 'Teknologi', 'kepemimpinan' => 'Kepemimpinan & kepanduan', 'lainnya' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean', 'kapasitas' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pembina(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pembina_id')->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return HasMany<EkskulAnggota, $this> */
    public function anggota(): HasMany
    {
        return $this->hasMany(EkskulAnggota::class);
    }

    /** @return HasMany<EkskulAnggota, $this> */
    public function anggotaAktif(): HasMany
    {
        return $this->hasMany(EkskulAnggota::class)->whereNull('keluar_pada');
    }
}
