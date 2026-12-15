<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pembayaran (pelunasan sebagian/penuh) utang usaha.
 *
 * @property int $id
 * @property string $nomor
 * @property int $utang_id
 * @property Carbon $tanggal
 * @property int $jumlah
 * @property int $pph23
 * @property int $akun_kas_id
 * @property string $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UtangPembayaran extends Model
{
    use HasPembuat;

    protected $table = 'utang_pembayaran';

    protected $fillable = ['nomor', 'utang_id', 'tanggal', 'jumlah', 'pph23', 'akun_kas_id', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer', 'pph23' => 'integer'];
    }

    /** @return BelongsTo<Utang, $this> */
    public function utang(): BelongsTo
    {
        return $this->belongsTo(Utang::class);
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }
}
