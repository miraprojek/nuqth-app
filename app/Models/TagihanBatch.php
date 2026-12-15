<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu kali penerbitan tagihan massal: satu jurnal agregat, rincian per santri di `tagihan` (subledger).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tagihan_jenis_id
 * @property string $periode
 * @property int $jumlah_tagihan
 * @property int $total
 * @property array<string, mixed>|null $filter
 * @property int|null $jurnal_id
 * @property-read TagihanJenis $jenis
 */
class TagihanBatch extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'tagihan_batch';

    protected $fillable = ['unit_id', 'tagihan_jenis_id', 'periode', 'jumlah_tagihan', 'total', 'filter', 'jurnal_id'];

    protected function casts(): array
    {
        return ['filter' => 'array', 'jumlah_tagihan' => 'integer', 'total' => 'integer'];
    }

    /** @return BelongsTo<TagihanJenis, $this> */
    public function jenis(): BelongsTo
    {
        return $this->belongsTo(TagihanJenis::class, 'tagihan_jenis_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return HasMany<Tagihan, $this> */
    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class);
    }
}
