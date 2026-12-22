<?php

namespace App\Models;

use App\Enums\StatusPengajuanIjazah;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pengajuan ijazah pondok: diajukan → terverifikasi (keuangan + akademik) → terbit, atau ditolak (Tahap 12D-2).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property string $asal
 * @property StatusPengajuanIjazah $status
 * @property int|null $diajukan_oleh
 * @property Carbon $diajukan_pada
 * @property int|null $keuangan_oleh
 * @property Carbon|null $keuangan_pada
 * @property int|null $akademik_oleh
 * @property Carbon|null $akademik_pada
 * @property int|null $disetujui_oleh
 * @property Carbon|null $disetujui_pada
 * @property int|null $ditolak_oleh
 * @property Carbon|null $ditolak_pada
 * @property string|null $alasan_tolak
 * @property string|null $catatan
 * @property array{nama_ayah?: string|null, tempat_lahir?: string|null}|null $data_arab
 * @property int|null $ijazah_id
 * @property-read Unit $unit
 */
class IjazahPengajuan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ijazah_pengajuan';

    protected $fillable = ['santri_id', 'unit_id', 'asal', 'status', 'diajukan_oleh', 'diajukan_pada', 'keuangan_oleh', 'keuangan_pada', 'akademik_oleh', 'akademik_pada', 'disetujui_oleh', 'disetujui_pada', 'ditolak_oleh', 'ditolak_pada', 'alasan_tolak', 'catatan', 'data_arab', 'ijazah_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusPengajuanIjazah::class, 'diajukan_pada' => 'datetime', 'keuangan_pada' => 'datetime', 'akademik_pada' => 'datetime', 'disetujui_pada' => 'datetime', 'ditolak_pada' => 'datetime', 'data_arab' => 'array'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes(['unit']); // pemilik di Portal tidak bertugas di unit
    }

    /** @return BelongsTo<Ijazah, $this> */
    public function ijazah(): BelongsTo
    {
        return $this->belongsTo(Ijazah::class)->withoutGlobalScopes();
    }

    /** @return HasMany<IjazahClearance, $this> */
    public function clearance(): HasMany
    {
        return $this->hasMany(IjazahClearance::class)->orderBy('id');
    }
}
