<?php

namespace App\Models;

use App\Enums\TindakanDisiplin;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tindakan disiplin yang dipicu ambang poin (sekali per ambang per tahun ajaran).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property int $santri_id
 * @property int $ambang_poin_id
 * @property TindakanDisiplin $tindakan
 * @property int $poin_saat_itu
 * @property Carbon $tanggal
 * @property int|null $surat_panggilan_id
 * @property string $status
 * @property string|null $catatan
 * @property-read Santri $santri
 * @property-read AmbangPoin $ambang
 * @property-read SuratPanggilan|null $suratPanggilan
 */
class TindakanSantri extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'tindakan_disiplin';

    protected $fillable = ['unit_id', 'tahun_ajaran_id', 'santri_id', 'ambang_poin_id', 'tindakan', 'poin_saat_itu', 'tanggal', 'surat_panggilan_id', 'status', 'catatan'];

    protected function casts(): array
    {
        return ['tindakan' => TindakanDisiplin::class, 'tanggal' => 'date'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<AmbangPoin, $this> */
    public function ambang(): BelongsTo
    {
        return $this->belongsTo(AmbangPoin::class, 'ambang_poin_id')->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<SuratPanggilan, $this> */
    public function suratPanggilan(): BelongsTo
    {
        return $this->belongsTo(SuratPanggilan::class)->withoutGlobalScopes(['unit', 'kelas']);
    }
}
