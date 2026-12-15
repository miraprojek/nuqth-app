<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal cicilan sebuah tagihan (hanya jadwal; tidak membuat jurnal). Umur piutang memakai jatuh tempo cicilan.
 *
 * @property int $id
 * @property int $tagihan_id
 * @property int $ke
 * @property int $jumlah
 * @property Carbon $jatuh_tempo
 */
class TagihanCicilan extends Model
{
    use HasPembuat;

    protected $table = 'tagihan_cicilan';

    protected $fillable = ['tagihan_id', 'ke', 'jumlah', 'jatuh_tempo'];

    protected function casts(): array
    {
        return ['ke' => 'integer', 'jumlah' => 'integer', 'jatuh_tempo' => 'date'];
    }

    /** @return BelongsTo<Tagihan, $this> */
    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class)->withoutGlobalScopes();
    }
}
