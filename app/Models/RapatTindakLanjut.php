<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Butir tindak lanjut rapat.
 *
 * @property int $id
 * @property int $rapat_id
 * @property string $uraian
 * @property int|null $pj_id
 * @property Carbon|null $tenggat
 * @property StatusLayanan $status
 * @property Carbon|null $selesai_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RapatTindakLanjut extends Model
{
    use HasPembuat;

    protected $table = 'rapat_tindak_lanjut';

    protected $fillable = ['rapat_id', 'uraian', 'pj_id', 'tenggat', 'status', 'selesai_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tenggat' => 'date', 'status' => StatusLayanan::class, 'selesai_pada' => 'datetime'];
    }

    /** @return BelongsTo<Rapat, $this> */
    public function rapat(): BelongsTo
    {
        return $this->belongsTo(Rapat::class, 'rapat_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pj(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pj_id');
    }
}
