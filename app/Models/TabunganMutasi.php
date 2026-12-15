<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Setoran/penarikan tabungan santri.
 *
 * @property int $id
 * @property string $nomor
 * @property int $tabungan_rekening_id
 * @property Carbon $tanggal
 * @property string $jenis
 * @property int $jumlah
 * @property int $saldo_setelah
 * @property int $akun_kas_id
 * @property string|null $keterangan
 * @property string $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TabunganMutasi extends Model
{
    use HasPembuat;

    protected $table = 'tabungan_mutasi';

    protected $fillable = ['nomor', 'tabungan_rekening_id', 'tanggal', 'jenis', 'jumlah', 'saldo_setelah', 'akun_kas_id', 'keterangan', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer', 'saldo_setelah' => 'integer'];
    }

    /** @return BelongsTo<TabunganRekening, $this> */
    public function rekening(): BelongsTo
    {
        return $this->belongsTo(TabunganRekening::class, 'tabungan_rekening_id');
    }
}
