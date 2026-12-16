<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bukti pendukung butir akreditasi.
 *
 * @property int $id
 * @property int $akreditasi_butir_id
 * @property int|null $dokumen_resmi_id
 * @property string $keterangan
 * @property string|null $tautan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AkreditasiBukti extends Model
{
    use HasPembuat;

    protected $table = 'akreditasi_bukti';

    protected $fillable = ['akreditasi_butir_id', 'dokumen_resmi_id', 'keterangan', 'tautan'];

    /** @return BelongsTo<AkreditasiButir, $this> */
    public function butir(): BelongsTo
    {
        return $this->belongsTo(AkreditasiButir::class, 'akreditasi_butir_id');
    }

    /** @return BelongsTo<DokumenResmi, $this> */
    public function dokumen(): BelongsTo
    {
        return $this->belongsTo(DokumenResmi::class, 'dokumen_resmi_id');
    }
}
