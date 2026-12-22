<?php

namespace App\Models;

use App\Enums\ModeNihai;
use App\Enums\SyaratIjazah;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pengaturan ijazah & transkrip per unit (Tahap 12D-2). Tanpa `ornamen_path`, pratinjau memakai ornamen contoh dan penerbitan resmi ditolak.
 *
 * @property int $id
 * @property int $unit_id
 * @property string|null $ornamen_path
 * @property string|null $nomor_sk
 * @property string|null $nspp
 * @property string|null $nama_arab
 * @property string|null $nama_latin
 * @property string|null $lokasi_arab
 * @property string|null $kota_arab
 * @property string|null $redaksi_mengajar
 * @property string|null $kode_serial
 * @property int $bobot_rapor
 * @property ModeNihai $mode_nihai
 * @property int $bobot_rapor_nihai
 * @property int $skala_hasil
 * @property list<string>|null $syarat
 * @property bool $wajib_nihai
 * @property bool $wajib_praktik
 * @property string|null $direktur_nama
 * @property string|null $kepala_nama
 */
class PengaturanIjazah extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'pengaturan_ijazah';

    public const KOLOM = ['nomor_sk', 'nspp', 'nama_arab', 'nama_latin', 'lokasi_arab', 'kota_arab', 'redaksi_mengajar', 'kode_serial', 'bobot_rapor', 'mode_nihai', 'bobot_rapor_nihai', 'skala_hasil', 'syarat', 'wajib_nihai', 'wajib_praktik', 'direktur_nama', 'kepala_nama'];

    protected $fillable = ['unit_id', 'ornamen_path', ...self::KOLOM];

    protected $attributes = ['bobot_rapor' => 60, 'mode_nihai' => 'kolom', 'bobot_rapor_nihai' => 60, 'skala_hasil' => 10, 'wajib_nihai' => false, 'wajib_praktik' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'bobot_rapor' => 'integer', 'mode_nihai' => ModeNihai::class, 'bobot_rapor_nihai' => 'integer', 'skala_hasil' => 'integer',
            'syarat' => 'array', 'wajib_nihai' => 'boolean', 'wajib_praktik' => 'boolean',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public static function untukUnit(int $unitId): self
    {
        return self::query()->withoutGlobalScopes()->where('unit_id', $unitId)->first() ?? new self(['unit_id' => $unitId]);
    }

    /** @return list<SyaratIjazah> syarat wajib + pilihan lembaga */
    public function syaratAktif(): array
    {
        return array_values(array_filter(SyaratIjazah::cases(), fn (SyaratIjazah $s): bool => in_array($s, SyaratIjazah::WAJIB, true) || in_array($s->value, $this->syarat ?? [], true)));
    }
}
