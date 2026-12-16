<?php

namespace App\Models;

use App\Enums\TahapSpmi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Satu standar mutu dalam siklus SPMI: penetapan → pelaksanaan → evaluasi → pengendalian → peningkatan (SPEC §6.9).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int $tahun
 * @property string $standar
 * @property string $target
 * @property TahapSpmi $tahap
 * @property array<string, array{catatan: string, tanggal: string, oleh: int|null}>|null $catatan_tahap
 * @property string|null $capaian
 * @property int|null $pj_user_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SpmiSiklus extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'spmi_siklus';

    protected $fillable = ['unit_id', 'tahun', 'standar', 'target', 'tahap', 'catatan_tahap', 'capaian', 'pj_user_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tahap' => TahapSpmi::class, 'catatan_tahap' => 'array', 'tahun' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<User, $this> */
    public function pj(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pj_user_id');
    }
}
