<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Baris anggaran (pagu per akun/uraian, komponen BOS untuk RKAS).
 *
 * @property int $id
 * @property int $anggaran_id
 * @property int $akun_id
 * @property string $uraian
 * @property string|null $komponen_bos
 * @property int $jumlah
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AnggaranBaris extends Model
{
    use HasPembuat;

    protected $table = 'anggaran_baris';

    protected $fillable = ['anggaran_id', 'akun_id', 'uraian', 'komponen_bos', 'jumlah'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer'];
    }

    /** @return BelongsTo<Anggaran, $this> */
    public function anggaran(): BelongsTo
    {
        return $this->belongsTo(Anggaran::class);
    }

    /** @return BelongsTo<Akun, $this> */
    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class)->withTrashed();
    }
}
