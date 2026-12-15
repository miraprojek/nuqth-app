<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Jadwal pemeliharaan berkala.
 *
 * @property int $id
 * @property int|null $inventaris_id
 * @property int|null $ruang_id
 * @property string $nama
 * @property int $interval_hari
 * @property Carbon $berikutnya
 * @property int|null $pj_user_id
 * @property bool $aktif
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PemeliharaanJadwal extends Model
{
    use HasPembuat;

    protected $table = 'pemeliharaan_jadwal';

    protected $fillable = ['inventaris_id', 'ruang_id', 'nama', 'interval_hari', 'berikutnya', 'pj_user_id', 'aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['interval_hari' => 'integer', 'berikutnya' => 'date', 'aktif' => 'boolean'];
    }

    /** @return BelongsTo<Inventaris, $this> */
    public function inventaris(): BelongsTo
    {
        return $this->belongsTo(Inventaris::class, 'inventaris_id');
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'ruang_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pj(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pj_user_id');
    }

    /** @return HasMany<PemeliharaanLog, $this> */
    public function log(): HasMany
    {
        return $this->hasMany(PemeliharaanLog::class, 'pemeliharaan_jadwal_id');
    }
}
