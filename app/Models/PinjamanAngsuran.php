<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Angsuran pinjaman pegawai (potong gaji atau setor tunai).
 *
 * @property int $id
 * @property int $pinjaman_pegawai_id
 * @property Carbon $tanggal
 * @property int $jumlah
 * @property string $sumber
 * @property int|null $gaji_slip_id
 * @property int|null $akun_kas_id
 * @property string $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PinjamanAngsuran extends Model
{
    use HasPembuat;

    protected $table = 'pinjaman_angsuran';

    protected $fillable = ['pinjaman_pegawai_id', 'tanggal', 'jumlah', 'sumber', 'gaji_slip_id', 'akun_kas_id', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer'];
    }

    /** @return BelongsTo<PinjamanPegawai, $this> */
    public function pinjaman(): BelongsTo
    {
        return $this->belongsTo(PinjamanPegawai::class, 'pinjaman_pegawai_id');
    }
}
