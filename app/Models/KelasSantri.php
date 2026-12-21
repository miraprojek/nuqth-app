<?php

namespace App\Models;

use App\Enums\StatusKelasSantri;
use App\Enums\TipeRombel;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat kelas santri (SPEC §7.3). Satu baris aktif per santri per tipe rombel (dijamin DB, D-135).
 *
 * @property int $id
 * @property int $kelas_id
 * @property int $santri_id
 * @property int $tahun_ajaran_id
 * @property TipeRombel $tipe_rombel
 * @property StatusKelasSantri $status
 * @property Carbon $mulai
 * @property Carbon|null $selesai
 * @property string|null $keterangan
 * @property-read Kelas $kelas
 * @property-read Santri $santri
 * @property-read TahunAjaran $tahunAjaran
 */
class KelasSantri extends Model
{
    use HasPembuat;

    protected $table = 'kelas_santri';

    protected $fillable = ['kelas_id', 'santri_id', 'tahun_ajaran_id', 'tipe_rombel', 'status', 'mulai', 'selesai', 'keterangan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusKelasSantri::class,
            'tipe_rombel' => TipeRombel::class,
            'mulai' => 'date',
            'selesai' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Selalu disalin dari kelasnya: tidak boleh berbeda dengan tipe rombel yang ditempati.
        static::creating(function (KelasSantri $baris): void {
            $baris->tipe_rombel = Kelas::query()->withoutGlobalScopes()->findOrFail($baris->kelas_id)->tipe_rombel;
        });
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class)->withTrashed();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class);
    }
}
