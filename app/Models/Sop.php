<?php

namespace App\Models;

use App\Enums\StatusSop;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Standar Operasional Prosedur dengan riwayat versi (SPEC §6.9).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode
 * @property string $judul
 * @property string $bidang
 * @property int|null $pemilik_user_id
 * @property int|null $versi_berlaku
 * @property StatusSop $status
 * @property string|null $alasan_cabut
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Sop extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'sop';

    protected $fillable = ['unit_id', 'kode', 'judul', 'bidang', 'pemilik_user_id', 'versi_berlaku', 'status', 'alasan_cabut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusSop::class, 'versi_berlaku' => 'integer'];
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

    /** @return BelongsTo<User, $this> */
    public function pemilik(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pemilik_user_id');
    }

    /** @return HasMany<SopVersi, $this> */
    public function versi(): HasMany
    {
        return $this->hasMany(SopVersi::class, 'sop_id');
    }

    /** @return HasMany<SopSasaran, $this> */
    public function sasaran(): HasMany
    {
        return $this->hasMany(SopSasaran::class);
    }
}
