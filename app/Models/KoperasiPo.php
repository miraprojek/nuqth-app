<?php

namespace App\Models;

use App\Enums\StatusKoperasi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pesanan barang (PO) koperasi ke vendor. PO tidak menjurnal; jurnal terbit saat barang diterima (D-207).
 *
 * @property int $id
 * @property string $nomor
 * @property int|null $unit_id
 * @property int $outlet_id
 * @property int $vendor_id
 * @property Carbon $tanggal
 * @property Carbon|null $perkiraan_datang
 * @property StatusKoperasi $status
 * @property int $total
 * @property string|null $catatan
 * @property string|null $alasan
 * @property int|null $diajukan_oleh
 * @property int|null $disetujui_oleh
 * @property Carbon|null $dipesan_at
 * @property array<string, mixed>|null $data
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Outlet $outlet
 * @property-read Vendor $vendor
 * @property-read User|null $pengaju
 * @property-read User|null $penyetuju
 */
class KoperasiPo extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'koperasi_po';

    protected $fillable = ['nomor', 'unit_id', 'outlet_id', 'vendor_id', 'tanggal', 'perkiraan_datang', 'status', 'total', 'catatan', 'alasan', 'diajukan_oleh', 'disetujui_oleh', 'dipesan_at', 'data'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusKoperasi::class, 'tanggal' => 'date', 'perkiraan_datang' => 'date', 'dipesan_at' => 'datetime', 'total' => 'integer', 'data' => 'array'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    /** @return HasMany<KoperasiPoItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(KoperasiPoItem::class)->orderBy('id');
    }

    /** @return HasMany<KoperasiTerima, $this> */
    public function terima(): HasMany
    {
        return $this->hasMany(KoperasiTerima::class)->orderBy('id');
    }
}
