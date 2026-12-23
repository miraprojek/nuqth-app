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
 * Sesi stock opname satu outlet: dihitung, diajukan, lalu disahkan orang lain (D-208).
 *
 * @property int $id
 * @property string $nomor
 * @property int|null $unit_id
 * @property int $outlet_id
 * @property int|null $kunci_aktif
 * @property StatusKoperasi $status
 * @property Carbon $tanggal
 * @property string|null $catatan
 * @property int|null $diajukan_oleh
 * @property int|null $disahkan_oleh
 * @property Carbon|null $disahkan_at
 * @property int|null $nilai_selisih
 * @property int|null $jurnal_id
 * @property array<string, mixed>|null $data
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Outlet $outlet
 * @property-read User|null $pengaju
 * @property-read User|null $pengesah
 */
class KoperasiOpname extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'koperasi_opname';

    protected $fillable = ['nomor', 'unit_id', 'outlet_id', 'kunci_aktif', 'status', 'tanggal', 'catatan', 'diajukan_oleh', 'disahkan_oleh', 'disahkan_at', 'nilai_selisih', 'jurnal_id', 'data'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusKoperasi::class, 'tanggal' => 'date', 'disahkan_at' => 'datetime', 'nilai_selisih' => 'integer', 'data' => 'array'];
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
    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function pengesah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disahkan_oleh');
    }

    /** @return HasMany<KoperasiOpnameItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(KoperasiOpnameItem::class)->orderBy('id');
    }
}
