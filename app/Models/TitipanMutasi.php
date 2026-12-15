<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mutasi saldo titipan (lebih bayar) santri: masuk dari kelebihan bayar, pakai untuk tagihan, kembali tunai (D-082).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property Carbon $tanggal
 * @property string $jenis
 * @property int $jumlah
 * @property int|null $pembayaran_id
 * @property int|null $akun_kas_id
 * @property string|null $keterangan
 * @property string $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TitipanMutasi extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'titipan_mutasi';

    protected $fillable = ['santri_id', 'unit_id', 'tanggal', 'jenis', 'jumlah', 'pembayaran_id', 'akun_kas_id', 'keterangan', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Pembayaran, $this> */
    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
