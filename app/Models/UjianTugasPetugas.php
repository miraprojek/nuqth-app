<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Petugas satu tugas pada satu hari: pegawai, santri, atau nama lain (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_tugas_id
 * @property Carbon $tanggal
 * @property int|null $pegawai_id
 * @property int|null $santri_id
 * @property string|null $nama_lain
 * @property bool $otomatis
 * @property-read UjianTugas $tugas
 * @property-read Pegawai|null $pegawai
 * @property-read Santri|null $santri
 */
class UjianTugasPetugas extends Model
{
    use HasPembuat;

    protected $table = 'ujian_tugas_petugas';

    protected $fillable = ['ujian_tugas_id', 'tanggal', 'pegawai_id', 'santri_id', 'nama_lain', 'otomatis'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'otomatis' => 'boolean',
        ];
    }

    /** @return BelongsTo<UjianTugas, $this> */
    public function tugas(): BelongsTo
    {
        return $this->belongsTo(UjianTugas::class, 'ujian_tugas_id');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id')->withoutGlobalScopes()->withTrashed();
    }

    public function nama(): string
    {
        return $this->pegawai?->user->name ?? $this->santri->nama ?? (string) $this->nama_lain;
    }
}
