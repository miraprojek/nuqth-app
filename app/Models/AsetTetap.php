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
 * Aset tetap (tanah, bangunan, kendaraan, peralatan) dengan penyusutan garis lurus otomatis tiap bulan.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string $kategori
 * @property int $akun_aset_id
 * @property int|null $unit_id
 * @property string|null $lokasi
 * @property Carbon $tanggal_perolehan
 * @property int $harga_perolehan
 * @property int $nilai_residu
 * @property int $umur_bulan
 * @property int $akumulasi_awal
 * @property int $akumulasi
 * @property Dana $dana
 * @property string $cara_perolehan
 * @property int|null $akun_kas_id
 * @property int|null $vendor_id
 * @property StatusDokumen $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AsetTetap extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'aset_tetap';

    protected $fillable = ['kode', 'nama', 'kategori', 'akun_aset_id', 'unit_id', 'lokasi', 'tanggal_perolehan', 'harga_perolehan', 'nilai_residu', 'umur_bulan', 'akumulasi_awal', 'akumulasi', 'dana', 'cara_perolehan', 'akun_kas_id', 'vendor_id', 'status', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal_perolehan' => 'date', 'harga_perolehan' => 'integer', 'nilai_residu' => 'integer', 'umur_bulan' => 'integer', 'akumulasi_awal' => 'integer', 'akumulasi' => 'integer', 'dana' => Dana::class, 'status' => StatusDokumen::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunAset(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_aset_id')->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    public function nilaiBuku(): int
    {
        return (int) $this->harga_perolehan - (int) $this->akumulasi;
    }

    public function disusutkan(): bool
    {
        return $this->umur_bulan > 0;
    }
}
