<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mutasi saldo belanja koperasi santri (top-up, belanja, batal).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property Carbon $tanggal
 * @property string $jenis
 * @property int $jumlah
 * @property int $saldo_setelah
 * @property string|null $referensi_type
 * @property int|null $referensi_id
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SaldoSantriMutasi extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'saldo_santri_mutasi';

    protected $fillable = ['santri_id', 'unit_id', 'tanggal', 'jenis', 'jumlah', 'saldo_setelah', 'referensi_type', 'referensi_id', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'jumlah' => 'integer', 'saldo_setelah' => 'integer'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
