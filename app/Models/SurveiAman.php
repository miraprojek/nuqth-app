<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Survei rasa aman (Program Pondok Aman & Nyaman / BSAN). Jawaban anonim — tidak menyimpan identitas.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $judul
 * @property string $kode
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property string $status
 */
class SurveiAman extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'survei_aman';

    protected $fillable = ['unit_id', 'judul', 'kode', 'mulai', 'selesai', 'status'];

    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return HasMany<SurveiAmanJawaban, $this> */
    public function jawaban(): HasMany
    {
        return $this->hasMany(SurveiAmanJawaban::class);
    }

    public function terbuka(?Carbon $pada = null): bool
    {
        $pada ??= now();

        return $this->status === 'dibuka' && $pada->toDateString() >= $this->mulai->toDateString()
            && $pada->toDateString() <= $this->selesai->toDateString();
    }
}
