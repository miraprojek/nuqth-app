<?php

namespace App\Models;

use App\Enums\Dana;
use App\Enums\JenisKas;
use App\Enums\StatusTransaksi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kas masuk/keluar & mutasi kas/bank (setor/tarik) — SPEC §6.11 Pembukuan Harian.
 *
 * @property int $id
 * @property string $nomor
 * @property int|null $unit_id
 * @property Carbon $tanggal
 * @property JenisKas $jenis
 * @property int $akun_kas_id
 * @property int $akun_lawan_id
 * @property int $jumlah
 * @property Dana $dana
 * @property string $keterangan
 * @property string|null $no_bukti
 * @property int|null $vendor_id
 * @property StatusTransaksi $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property-read Akun $akunKas
 * @property-read Akun $akunLawan
 * @property-read Vendor|null $vendor
 */
class KasTransaksi extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'kas_transaksi';

    protected $fillable = ['nomor', 'unit_id', 'tanggal', 'jenis', 'akun_kas_id', 'akun_lawan_id', 'jumlah', 'dana', 'keterangan', 'no_bukti', 'vendor_id', 'status', 'jurnal_id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jenis' => JenisKas::class, 'jumlah' => 'integer', 'dana' => Dana::class, 'status' => StatusTransaksi::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunLawan(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_lawan_id')->withTrashed();
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }
}
