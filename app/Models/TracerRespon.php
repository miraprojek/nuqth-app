<?php

namespace App\Models;

use App\Enums\KegiatanAlumni;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jawaban tracer study (satu per alumni per periode).
 *
 * @property int $id
 * @property int $alumni_id
 * @property int $periode
 * @property KegiatanAlumni $kegiatan
 * @property string|null $instansi
 * @property string|null $kota
 * @property int|null $relevansi
 * @property int|null $kepuasan
 * @property string|null $rentang_penghasilan
 * @property string|null $saran
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TracerRespon extends Model
{
    protected $table = 'tracer_respon';

    protected $fillable = ['alumni_id', 'periode', 'kegiatan', 'instansi', 'kota', 'relevansi', 'kepuasan', 'rentang_penghasilan', 'saran'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['periode' => 'integer', 'kegiatan' => KegiatanAlumni::class, 'relevansi' => 'integer', 'kepuasan' => 'integer'];
    }

    /** @return BelongsTo<Alumni, $this> */
    public function alumni(): BelongsTo
    {
        return $this->belongsTo(Alumni::class, 'alumni_id');
    }
}
