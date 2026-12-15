<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Rekening tabungan santri (saldo = liabilitas pondok kepada santri).
 *
 * @property int $id
 * @property string $nomor
 * @property int $santri_id
 * @property int $unit_id
 * @property int $saldo
 * @property StatusDokumen $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TabunganRekening extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'tabungan_rekening';

    protected $fillable = ['nomor', 'santri_id', 'unit_id', 'saldo', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['saldo' => 'integer', 'status' => StatusDokumen::class];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<TabunganMutasi, $this> */
    public function mutasi(): HasMany
    {
        return $this->hasMany(TabunganMutasi::class, 'tabungan_rekening_id');
    }
}
