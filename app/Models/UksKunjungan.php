<?php

namespace App\Models;

use App\Enums\KondisiPulangUks;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Kunjungan UKS/Poskestren (SPEC §6.7). Rincian kesehatan dienkripsi (SPEC §14) & disembunyikan dari serialisasi.
 * `prioritas` = dijemput wali / dirujuk RS (notifikasi WA nyata di Fase 8).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property Carbon $waktu_datang
 * @property string $keluhan
 * @property string|null $suhu
 * @property string|null $tindakan
 * @property string|null $obat
 * @property KondisiPulangUks|null $kondisi_pulang
 * @property bool $prioritas
 * @property string|null $rujukan_ke
 * @property Carbon|null $waktu_selesai
 * @property string|null $catatan
 * @property int|null $petugas_id
 * @property-read Santri $santri
 * @property-read User|null $petugas
 */
class UksKunjungan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'uks_kunjungan';

    protected $fillable = ['unit_id', 'santri_id', 'waktu_datang', 'keluhan', 'suhu', 'tindakan', 'obat', 'kondisi_pulang', 'prioritas', 'rujukan_ke', 'waktu_selesai', 'catatan', 'petugas_id'];

    protected $hidden = ['keluhan', 'tindakan', 'obat', 'catatan'];

    protected function casts(): array
    {
        return [
            'waktu_datang' => 'datetime',
            'waktu_selesai' => 'datetime',
            'keluhan' => 'encrypted',
            'tindakan' => 'encrypted',
            'obat' => 'encrypted',
            'catatan' => 'encrypted',
            'kondisi_pulang' => KondisiPulangUks::class,
            'prioritas' => 'boolean',
            'suhu' => 'decimal:1',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<User, $this> */
    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function selesai(): bool
    {
        return $this->waktu_selesai !== null;
    }
}
