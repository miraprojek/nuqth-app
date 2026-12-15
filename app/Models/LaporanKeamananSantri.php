<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Santri yang dilaporkan tidak ada di kelas pada satu laporan keamanan.
 *
 * @property int $id
 * @property int $laporan_id
 * @property int $santri_id
 * @property string|null $keterangan
 * @property-read Santri $santri
 */
class LaporanKeamananSantri extends Model
{
    protected $table = 'laporan_keamanan_santri';

    protected $fillable = ['laporan_id', 'santri_id', 'keterangan'];

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes();
    }
}
