<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Mutasi saldo belanja pegawai: reward masuk, belanja di koperasi, dan pembatalannya (D-216).
 *
 * @property int $id
 * @property int $pegawai_id
 * @property Carbon $tanggal
 * @property string $jenis
 * @property int $jumlah
 * @property int $saldo_setelah
 * @property string|null $referensi_type
 * @property int|null $referensi_id
 * @property int|null $jurnal_id
 */
class SaldoPegawaiMutasi extends Model
{
    use HasPembuat;

    protected $table = 'saldo_pegawai_mutasi';

    protected $fillable = ['pegawai_id', 'tanggal', 'jenis', 'jumlah', 'saldo_setelah', 'referensi_type', 'referensi_id', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer', 'saldo_setelah' => 'integer'];
    }
}
