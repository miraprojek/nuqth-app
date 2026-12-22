<?php

namespace App\Models;

use App\Enums\SyaratIjazah;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Hasil terakhir pemeriksaan satu syarat pada pengajuan ijazah, beserta dispensasinya (Tahap 12D-2).
 *
 * @property int $id
 * @property int $ijazah_pengajuan_id
 * @property SyaratIjazah $syarat
 * @property bool $terpenuhi
 * @property int $nominal
 * @property list<string>|null $rincian
 * @property string|null $dispensasi_alasan
 * @property int|null $dispensasi_oleh
 * @property Carbon|null $dispensasi_pada
 * @property int|null $dispensasi_nominal
 * @property-read IjazahPengajuan $pengajuan
 */
class IjazahClearance extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'ijazah_clearance';

    protected $fillable = ['ijazah_pengajuan_id', 'syarat', 'terpenuhi', 'nominal', 'rincian', 'dispensasi_alasan', 'dispensasi_oleh', 'dispensasi_pada', 'dispensasi_nominal'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['syarat' => SyaratIjazah::class, 'terpenuhi' => 'boolean', 'nominal' => 'integer', 'rincian' => 'array', 'dispensasi_pada' => 'datetime', 'dispensasi_nominal' => 'integer'];
    }

    /** Lolos bila terpenuhi, atau dispensasinya masih mencakup nominal sekarang. */
    public function lolos(): bool
    {
        return $this->terpenuhi || ($this->dispensasi_pada !== null && $this->syarat->bisaDispensasi() && $this->nominal <= (int) $this->dispensasi_nominal);
    }

    /** @return BelongsTo<IjazahPengajuan, $this> */
    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(IjazahPengajuan::class, 'ijazah_pengajuan_id')->withoutGlobalScopes();
    }
}
