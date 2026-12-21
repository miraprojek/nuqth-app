<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Butir timeline persiapan event ujian (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property string $judul
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property int|null $pic_pegawai_id
 * @property int $progres
 * @property int $urutan
 * @property-read Pegawai|null $pic
 */
class UjianAgenda extends Model
{
    use HasPembuat;

    protected $table = 'ujian_agenda';

    protected $fillable = ['ujian_event_id', 'judul', 'mulai', 'selesai', 'pic_pegawai_id', 'progres', 'urutan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mulai' => 'date',
            'selesai' => 'date',
            'progres' => 'integer',
            'urutan' => 'integer',
        ];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pic(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pic_pegawai_id')->withoutGlobalScopes()->withTrashed();
    }
}
