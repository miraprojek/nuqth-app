<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Panitia event ujian; sumber draf SK Panitia & Surat Tugas (Tahap 12C-2, dipakai lagi 12G).
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int $pegawai_id
 * @property string $jabatan
 * @property string|null $seksi
 * @property string|null $uraian
 * @property int $urutan
 * @property-read Pegawai $pegawai
 */
class UjianKepanitiaan extends Model
{
    use HasPembuat;

    protected $table = 'ujian_kepanitiaan';

    protected $fillable = ['ujian_event_id', 'pegawai_id', 'jabatan', 'seksi', 'uraian', 'urutan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
        ];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes()->withTrashed();
    }
}
