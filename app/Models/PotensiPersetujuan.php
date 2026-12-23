<?php

namespace App\Models;

use App\Enums\CaraPersetujuanPotensi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Persetujuan wali untuk asesmen EQ, SQ, IQ, dan penalaran (§B2 butir 4). Satu baris aktif per santri; perubahan menutup baris lama.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property int|null $wali_user_id
 * @property list<string> $cakupan
 * @property bool $disetujui
 * @property CaraPersetujuanPotensi $cara
 * @property string|null $bukti_path
 * @property Carbon|null $disetujui_at
 * @property Carbon|null $dicabut_at
 * @property string|null $alasan_cabut
 * @property-read Santri $santri
 * @property-read User|null $wali
 */
class PotensiPersetujuan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_persetujuan';

    protected $fillable = ['unit_id', 'santri_id', 'wali_user_id', 'cakupan', 'disetujui', 'cara', 'bukti_path', 'disetujui_at', 'dicabut_at', 'alasan_cabut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'santri_id' => 'integer',
            'wali_user_id' => 'integer',
            'cakupan' => 'array',
            'disetujui' => 'boolean',
            'cara' => CaraPersetujuanPotensi::class,
            'disetujui_at' => 'datetime',
            'dicabut_at' => 'datetime',
        ];
    }

    /** @param  Builder<PotensiPersetujuan>  $query */
    public function scopeBerlaku(Builder $query): void
    {
        $query->where('disetujui', true)->whereNull('dicabut_at');
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id')->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function wali(): BelongsTo
    {
        return $this->belongsTo(User::class, 'wali_user_id');
    }
}
