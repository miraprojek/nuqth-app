<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tarif honor mengajar per jam pelajaran: khusus pegawai, per status kepegawaian, atau bawaan unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int|null $pegawai_id
 * @property string|null $status_kepegawaian
 * @property int $tarif_per_jam
 * @property Carbon $berlaku_mulai
 * @property string|null $keterangan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class HonorTarif extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'honor_tarif';

    protected $fillable = ['unit_id', 'pegawai_id', 'status_kepegawaian', 'tarif_per_jam', 'berlaku_mulai', 'keterangan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tarif_per_jam' => 'integer', 'berlaku_mulai' => 'date'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
