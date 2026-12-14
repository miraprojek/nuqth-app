<?php

namespace App\Models;

use App\Enums\CaraPersetujuan;
use App\Enums\JenisPersetujuanData;
use App\Enums\StatusPersetujuanData;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Riwayat persetujuan wali atas pemrosesan GPS & wajah anak (SPEC §14 UU PDP).
 * Baris terbaru per santri+jenis adalah yang berlaku (App\Queries\PersetujuanBerlaku).
 *
 * @property int $id
 * @property int $santri_id
 * @property int|null $wali_id
 * @property JenisPersetujuanData $jenis
 * @property StatusPersetujuanData $status
 * @property CaraPersetujuan $cara
 * @property Carbon $berlaku_pada
 * @property string|null $catatan
 * @property int|null $dicatat_oleh
 * @property-read Santri $santri
 * @property-read Wali|null $wali
 * @property-read User|null $pencatat
 */
class PersetujuanData extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'persetujuan_data';

    protected $fillable = ['santri_id', 'wali_id', 'jenis', 'status', 'cara', 'berlaku_pada', 'catatan', 'dicatat_oleh'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'jenis' => JenisPersetujuanData::class,
            'status' => StatusPersetujuanData::class,
            'cara' => CaraPersetujuan::class,
            'berlaku_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Wali, $this> */
    public function wali(): BelongsTo
    {
        return $this->belongsTo(Wali::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
