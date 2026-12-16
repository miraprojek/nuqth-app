<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tugas tambahan pegawai ber-SK (SPEC §6.8).
 *
 * @property int $id
 * @property int $pegawai_id
 * @property int|null $unit_id
 * @property string $tugas
 * @property string|null $nomor_sk
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property int $jam_ekuivalen
 * @property string|null $keterangan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TugasTambahan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tugas_tambahan';

    protected $fillable = ['pegawai_id', 'unit_id', 'tugas', 'nomor_sk', 'mulai', 'selesai', 'jam_ekuivalen', 'keterangan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date', 'jam_ekuivalen' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
