<?php

namespace App\Models;

use App\Enums\JenisInsiden;
use App\Enums\TingkatInsiden;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Log insiden ujian tulis (ruang-sesi) atau lisan (majelis) (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int|null $ujian_ruang_sesi_id
 * @property int|null $ujian_lisan_majelis_id
 * @property int|null $ujian_event_peserta_id
 * @property JenisInsiden $jenis
 * @property TingkatInsiden $tingkat
 * @property string $kronologi
 * @property string|null $tindakan
 * @property bool $selesai
 * @property Carbon $pada
 * @property-read UjianEvent $event
 * @property-read UjianRuangSesi|null $ruangSesi
 * @property-read UjianLisanMajelis|null $majelis
 * @property-read UjianEventPeserta|null $peserta
 */
class UjianInsiden extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'ujian_insiden';

    protected $fillable = ['ujian_event_id', 'ujian_ruang_sesi_id', 'ujian_lisan_majelis_id', 'ujian_event_peserta_id', 'jenis', 'tingkat', 'kronologi', 'tindakan', 'selesai', 'pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisInsiden::class,
            'tingkat' => TingkatInsiden::class,
            'selesai' => 'boolean',
            'pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<UjianRuangSesi, $this> */
    public function ruangSesi(): BelongsTo
    {
        return $this->belongsTo(UjianRuangSesi::class, 'ujian_ruang_sesi_id');
    }

    /** @return BelongsTo<UjianLisanMajelis, $this> */
    public function majelis(): BelongsTo
    {
        return $this->belongsTo(UjianLisanMajelis::class, 'ujian_lisan_majelis_id');
    }

    /** @return BelongsTo<UjianEventPeserta, $this> */
    public function peserta(): BelongsTo
    {
        return $this->belongsTo(UjianEventPeserta::class, 'ujian_event_peserta_id');
    }
}
