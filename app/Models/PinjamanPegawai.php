<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pinjaman pegawai (kasbon) yang diangsur lewat potong gaji atau tunai.
 *
 * @property int $id
 * @property string $nomor
 * @property int $pegawai_id
 * @property int|null $unit_id
 * @property Carbon $tanggal
 * @property int $jumlah
 * @property int $tenor_bulan
 * @property int $cicilan
 * @property int $terbayar
 * @property int $akun_kas_id
 * @property string|null $keterangan
 * @property StatusDokumen $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PinjamanPegawai extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'pinjaman_pegawai';

    protected $fillable = ['nomor', 'pegawai_id', 'unit_id', 'tanggal', 'jumlah', 'tenor_bulan', 'cicilan', 'terbayar', 'akun_kas_id', 'keterangan', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer', 'cicilan' => 'integer', 'terbayar' => 'integer', 'status' => StatusDokumen::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withTrashed();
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
