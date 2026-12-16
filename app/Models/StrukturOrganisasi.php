<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Struktur organisasi pondok/unit (SPEC §6.9 Administrasi Pondok).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $jabatan
 * @property int|null $user_id
 * @property string|null $nama_pejabat
 * @property int|null $atasan_id
 * @property int $urutan
 * @property string|null $nomor_sk
 * @property Carbon|null $mulai
 * @property Carbon|null $selesai
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StrukturOrganisasi extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'struktur_organisasi';

    protected $fillable = ['unit_id', 'jabatan', 'user_id', 'nama_pejabat', 'atasan_id', 'urutan', 'nomor_sk', 'mulai', 'selesai'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date', 'urutan' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<StrukturOrganisasi, $this> */
    public function atasan(): BelongsTo
    {
        return $this->belongsTo(StrukturOrganisasi::class, 'atasan_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
