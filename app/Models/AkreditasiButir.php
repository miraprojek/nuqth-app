<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Butir instrumen akreditasi & penilaian mandiri (modul ⚙ akreditasi).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $standar
 * @property string $kode
 * @property string $uraian
 * @property int $bobot
 * @property int|null $skor
 * @property string|null $catatan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AkreditasiButir extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'akreditasi_butir';

    protected $fillable = ['unit_id', 'standar', 'kode', 'uraian', 'bobot', 'skor', 'catatan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['bobot' => 'integer', 'skor' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return HasMany<AkreditasiBukti, $this> */
    public function bukti(): HasMany
    {
        return $this->hasMany(AkreditasiBukti::class, 'akreditasi_butir_id');
    }
}
