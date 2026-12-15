<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Setoran PPh ke kas negara (NTPN) yang melunasi bukti potong satu masa.
 *
 * @property int $id
 * @property string $nomor
 * @property string $jenis
 * @property int $tahun
 * @property int $bulan
 * @property Carbon $tanggal
 * @property int $jumlah
 * @property string|null $ntpn
 * @property int $akun_kas_id
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PajakSetor extends Model
{
    use HasPembuat;

    protected $table = 'pajak_setor';

    protected $fillable = ['nomor', 'jenis', 'tahun', 'bulan', 'tanggal', 'jumlah', 'ntpn', 'akun_kas_id', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer'];
    }
}
