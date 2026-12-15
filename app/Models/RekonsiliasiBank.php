<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Rekonsiliasi bank bulanan: saldo rekening koran vs buku (SPEC §6.11).
 *
 * @property int $id
 * @property int $akun_kas_id
 * @property int $tahun
 * @property int $bulan
 * @property Carbon $tanggal
 * @property int $saldo_rekening_koran
 * @property int $saldo_buku
 * @property int $setoran_dalam_perjalanan
 * @property int $cek_beredar
 * @property int $biaya_bank
 * @property int $pendapatan_bunga
 * @property int $selisih
 * @property string|null $catatan
 * @property int|null $jurnal_id
 * @property-read Akun $akunKas
 */
class RekonsiliasiBank extends Model
{
    use HasPembuat;

    protected $table = 'rekonsiliasi_bank';

    protected $fillable = ['akun_kas_id', 'tahun', 'bulan', 'tanggal', 'saldo_rekening_koran', 'saldo_buku', 'setoran_dalam_perjalanan', 'cek_beredar', 'biaya_bank', 'pendapatan_bunga', 'selisih', 'catatan', 'jurnal_id'];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date', 'tahun' => 'integer', 'bulan' => 'integer', 'saldo_rekening_koran' => 'integer', 'saldo_buku' => 'integer',
            'setoran_dalam_perjalanan' => 'integer', 'cek_beredar' => 'integer', 'biaya_bank' => 'integer', 'pendapatan_bunga' => 'integer', 'selisih' => 'integer',
        ];
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }
}
