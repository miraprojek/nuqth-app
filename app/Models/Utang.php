<?php

namespace App\Models;

use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Utang usaha ke vendor (faktur), dibayar bertahap; PPh 23 dapat dipotong saat bayar.
 *
 * @property int $id
 * @property string $nomor
 * @property int $vendor_id
 * @property int|null $unit_id
 * @property Carbon $tanggal
 * @property Carbon $jatuh_tempo
 * @property string|null $no_faktur
 * @property string $keterangan
 * @property int $akun_debit_id
 * @property Dana $dana
 * @property int $jumlah
 * @property int $terbayar
 * @property bool $kena_pph23
 * @property StatusDokumen $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Utang extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'utang';

    protected $fillable = ['nomor', 'vendor_id', 'unit_id', 'tanggal', 'jatuh_tempo', 'no_faktur', 'keterangan', 'akun_debit_id', 'dana', 'jumlah', 'terbayar', 'kena_pph23', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jatuh_tempo' => 'date', 'dana' => Dana::class, 'jumlah' => 'integer', 'terbayar' => 'integer', 'kena_pph23' => 'boolean', 'status' => StatusDokumen::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunDebit(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_debit_id')->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function sisa(): int
    {
        return max(0, (int) $this->jumlah - (int) $this->terbayar);
    }
}
