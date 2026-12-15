<?php

namespace App\Models;

use App\Enums\JenisPotongan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Diskon/beasiswa/subsidi atas tagihan (SPEC §9 butir 1). Dibatalkan lewat void, tidak dihapus.
 *
 * @property int $id
 * @property int $tagihan_id
 * @property int $unit_id
 * @property JenisPotongan $jenis
 * @property int $jumlah
 * @property string $keterangan
 * @property string $status aktif|batal
 * @property int|null $jurnal_id
 * @property-read Tagihan $tagihan
 */
class TagihanPotongan extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'tagihan_potongan';

    protected $fillable = ['tagihan_id', 'unit_id', 'jenis', 'jumlah', 'keterangan', 'status', 'jurnal_id'];

    protected function casts(): array
    {
        return ['jenis' => JenisPotongan::class, 'jumlah' => 'integer'];
    }

    /** @return BelongsTo<Tagihan, $this> */
    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class)->withoutGlobalScopes();
    }
}
