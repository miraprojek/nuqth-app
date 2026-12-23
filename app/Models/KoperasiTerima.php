<?php

namespace App\Models;

use App\Enums\StatusKoperasi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Penerimaan barang dari satu PO (boleh bertahap); satu penerimaan = satu jurnal (D-207).
 *
 * @property int $id
 * @property string $nomor
 * @property string|null $kunci
 * @property int|null $unit_id
 * @property int $koperasi_po_id
 * @property Carbon $tanggal
 * @property string|null $no_faktur
 * @property string $cara_bayar
 * @property int $total
 * @property int|null $utang_id
 * @property int|null $jurnal_id
 * @property StatusKoperasi $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read KoperasiPo $po
 * @property-read Utang|null $utang
 */
class KoperasiTerima extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'koperasi_terima';

    protected $fillable = ['nomor', 'kunci', 'unit_id', 'koperasi_po_id', 'tanggal', 'no_faktur', 'cara_bayar', 'total', 'utang_id', 'jurnal_id', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusKoperasi::class, 'tanggal' => 'date', 'total' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<KoperasiPo, $this> */
    public function po(): BelongsTo
    {
        return $this->belongsTo(KoperasiPo::class, 'koperasi_po_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<Utang, $this> */
    public function utang(): BelongsTo
    {
        return $this->belongsTo(Utang::class)->withoutGlobalScopes(['unit']);
    }

    /** @return HasMany<KoperasiTerimaItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(KoperasiTerimaItem::class)->orderBy('id');
    }
}
