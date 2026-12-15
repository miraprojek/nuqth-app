<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Penggajian satu bulan per unit (draf → persetujuan bila ≥ ambang → diposting → dibayar).
 *
 * @property int $id
 * @property string $nomor
 * @property int $tahun
 * @property int $bulan
 * @property int|null $unit_id
 * @property StatusDokumen $status
 * @property int $jumlah_pegawai
 * @property int $total_bruto
 * @property int $total_potongan
 * @property int $total_neto
 * @property Carbon|null $tanggal_posting
 * @property int|null $jurnal_id
 * @property Carbon|null $tanggal_bayar
 * @property int|null $akun_kas_id
 * @property int|null $jurnal_bayar_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $kunci_aktif
 */
class GajiPeriode extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'gaji_periode';

    protected $fillable = ['nomor', 'tahun', 'bulan', 'unit_id', 'status', 'jumlah_pegawai', 'total_bruto', 'total_potongan', 'total_neto', 'tanggal_posting', 'jurnal_id', 'tanggal_bayar', 'akun_kas_id', 'jurnal_bayar_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusDokumen::class, 'total_bruto' => 'integer', 'total_potongan' => 'integer', 'total_neto' => 'integer', 'tanggal_posting' => 'date', 'tanggal_bayar' => 'date'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }

    /** @return HasMany<GajiSlip, $this> */
    public function slip(): HasMany
    {
        return $this->hasMany(GajiSlip::class, 'gaji_periode_id');
    }
}
