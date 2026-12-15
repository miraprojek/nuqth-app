<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Opname (hitung fisik) kas tunai, wajib bulanan (SPEC §6.11). Selisih dibukukan lewat jurnal penyesuaian.
 *
 * @property int $id
 * @property int $akun_kas_id
 * @property Carbon $tanggal
 * @property int $tahun
 * @property int $bulan
 * @property int $saldo_buku
 * @property int $saldo_fisik
 * @property int $selisih
 * @property array<string, int>|null $rincian
 * @property string|null $keterangan
 * @property int|null $jurnal_id
 * @property-read Akun $akunKas
 */
class OpnameKas extends Model
{
    use HasPembuat;

    protected $table = 'opname_kas';

    protected $fillable = ['akun_kas_id', 'tanggal', 'tahun', 'bulan', 'saldo_buku', 'saldo_fisik', 'selisih', 'rincian', 'keterangan', 'jurnal_id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'tahun' => 'integer', 'bulan' => 'integer', 'saldo_buku' => 'integer', 'saldo_fisik' => 'integer', 'selisih' => 'integer', 'rincian' => 'array'];
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }
}
