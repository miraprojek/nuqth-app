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
 * Shift kasir satu outlet: modal awal, hitungan laci, selisih, dan setoran (D-206).
 *
 * @property int $id
 * @property string $nomor
 * @property int|null $unit_id
 * @property int $outlet_id
 * @property int|null $kasir_id
 * @property int|null $kunci_buka
 * @property StatusKoperasi $status
 * @property Carbon $dibuka_at
 * @property Carbon|null $ditutup_at
 * @property int $modal_awal
 * @property int|null $kas_sistem
 * @property int|null $kas_fisik
 * @property int|null $selisih
 * @property array<int|string, int>|null $pecahan
 * @property int|null $setoran
 * @property int|null $akun_setoran_id
 * @property string|null $catatan_kasir
 * @property string|null $catatan_verifikasi
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_at
 * @property int|null $jurnal_id
 * @property array<string, mixed>|null $data
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Outlet $outlet
 * @property-read User|null $kasir
 * @property-read User|null $pemverifikasi
 * @property-read Akun|null $akunSetoran
 */
class KoperasiShift extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'koperasi_shift';

    protected $fillable = ['nomor', 'unit_id', 'outlet_id', 'kasir_id', 'kunci_buka', 'status', 'dibuka_at', 'ditutup_at', 'modal_awal', 'kas_sistem', 'kas_fisik',
        'selisih', 'pecahan', 'setoran', 'akun_setoran_id', 'catatan_kasir', 'catatan_verifikasi', 'diverifikasi_oleh', 'diverifikasi_at', 'jurnal_id', 'data'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusKoperasi::class, 'dibuka_at' => 'datetime', 'ditutup_at' => 'datetime', 'diverifikasi_at' => 'datetime', 'modal_awal' => 'integer',
            'kas_sistem' => 'integer', 'kas_fisik' => 'integer', 'selisih' => 'integer', 'setoran' => 'integer', 'pecahan' => 'array', 'data' => 'array'];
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

    /** @return BelongsTo<User, $this> */
    public function kasir(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kasir_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pemverifikasi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunSetoran(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_setoran_id')->withTrashed();
    }

    /** @return HasMany<Penjualan, $this> */
    public function penjualan(): HasMany
    {
        return $this->hasMany(Penjualan::class, 'shift_id')->withoutGlobalScopes(['unit']);
    }
}
