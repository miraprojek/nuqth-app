<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pengajuan reward asatidz dan pegawai (D-216): satu pengajuan, banyak penerima, satu jurnal. Sumber `shu` memakai pos insentif sebuah SHU.
 *
 * @property int $id
 * @property string $nomor
 * @property int $unit_id
 * @property string $sumber
 * @property int|null $koperasi_shu_id
 * @property Carbon $tanggal
 * @property string $alasan
 * @property int $total
 * @property StatusDokumen $status
 * @property int|null $diajukan_oleh
 * @property int|null $diputus_oleh
 * @property Carbon|null $diputus_at
 * @property string|null $catatan_putusan
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property-read Unit $unit
 * @property-read KoperasiShu|null $shu
 * @property-read User|null $pengaju
 * @property-read User|null $pemutus
 */
class RewardPegawai extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    public const SUMBER = ['kinerja' => 'Kinerja', 'shu' => 'Insentif SHU koperasi'];

    protected $table = 'reward_pegawai';

    protected $fillable = ['nomor', 'unit_id', 'sumber', 'koperasi_shu_id', 'tanggal', 'alasan', 'total', 'status', 'diajukan_oleh', 'diputus_oleh', 'diputus_at', 'catatan_putusan', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'total' => 'integer', 'status' => StatusDokumen::class, 'diputus_at' => 'datetime'];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<KoperasiShu, $this> */
    public function shu(): BelongsTo
    {
        return $this->belongsTo(KoperasiShu::class, 'koperasi_shu_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<User, $this> */
    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputus_oleh');
    }

    /** @return HasMany<RewardPegawaiItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(RewardPegawaiItem::class);
    }
}
