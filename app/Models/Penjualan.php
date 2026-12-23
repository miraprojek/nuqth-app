<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Transaksi kasir koperasi (tunai, saldo santri, atau saldo pegawai).
 *
 * @property int $id
 * @property string $nomor
 * @property string|null $kunci
 * @property int $outlet_id
 * @property int|null $santri_id
 * @property int|null $pegawai_id
 * @property Carbon $tanggal
 * @property string $metode
 * @property int $total
 * @property int $total_hpp
 * @property int $uang_diterima
 * @property StatusDokumen $status
 * @property int|null $kasir_id
 * @property int|null $shift_id
 * @property int|null $batal_shift_id
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Penjualan extends Model
{
    use HasPembuat, TerikatOutlet;

    /** Metode bayar → label. */
    public const METODE = ['tunai' => 'Tunai', 'saldo' => 'Saldo santri', 'saldo_pegawai' => 'Saldo pegawai'];

    protected $table = 'penjualan';

    protected $fillable = ['nomor', 'kunci', 'outlet_id', 'santri_id', 'pegawai_id', 'tanggal', 'metode', 'total', 'total_hpp', 'uang_diterima', 'status', 'kasir_id', 'shift_id', 'batal_shift_id', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'total' => 'integer', 'total_hpp' => 'integer', 'uang_diterima' => 'integer', 'status' => StatusDokumen::class];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes();
    }

    public static function labelMetode(string $metode): string
    {
        return $metode === 'saldo' ? 'Saldo '.istilah('santri') : self::METODE[$metode] ?? $metode;
    }

    /** @return BelongsTo<User, $this> */
    public function kasir(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kasir_id');
    }

    /** @return HasMany<PenjualanItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(PenjualanItem::class, 'penjualan_id');
    }
}
