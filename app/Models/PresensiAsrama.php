<?php

namespace App\Models;

use App\Enums\SesiAsrama;
use App\Enums\StatusPresensiAsrama;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Presensi malam/subuh per kamar (SPEC §6.7). Unik per santri × tanggal × sesi.
 *
 * @property int $id
 * @property int $kamar_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property SesiAsrama $sesi
 * @property StatusPresensiAsrama $status
 * @property string|null $keterangan
 * @property int|null $izin_santri_id
 * @property int|null $dicatat_oleh
 * @property-read Kamar $kamar
 * @property-read Santri $santri
 */
class PresensiAsrama extends Model
{
    use HasPembuat;

    protected $table = 'presensi_asrama';

    protected $fillable = ['kamar_id', 'santri_id', 'tanggal', 'sesi', 'status', 'keterangan', 'izin_santri_id', 'dicatat_oleh'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'sesi' => SesiAsrama::class, 'status' => StatusPresensiAsrama::class];
    }

    /** @return BelongsTo<Kamar, $this> */
    public function kamar(): BelongsTo
    {
        return $this->belongsTo(Kamar::class);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
