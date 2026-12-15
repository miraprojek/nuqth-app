<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Belanja Dana BOS terhadap baris RKAS (dana dengan pembatasan).
 *
 * @property int $id
 * @property string $nomor
 * @property int $anggaran_baris_id
 * @property int|null $unit_id
 * @property Carbon $tanggal
 * @property string $uraian
 * @property string $komponen_bos
 * @property int $jumlah
 * @property int $akun_kas_id
 * @property string|null $no_bukti
 * @property string $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BosRealisasi extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'bos_realisasi';

    protected $fillable = ['nomor', 'anggaran_baris_id', 'unit_id', 'tanggal', 'uraian', 'komponen_bos', 'jumlah', 'akun_kas_id', 'no_bukti', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<AnggaranBaris, $this> */
    public function baris(): BelongsTo
    {
        return $this->belongsTo(AnggaranBaris::class, 'anggaran_baris_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
