<?php

namespace App\Models;

use App\Enums\RespondenPotensi;
use App\Enums\StatusLembarPotensi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Lembar jawaban satu peserta pada satu sesi. `kelas_id` dibekukan saat mulai; `slot` menjaga satu lembar aktif per pengisi.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $sesi_id
 * @property int $santri_id
 * @property int|null $kelas_id
 * @property RespondenPotensi $responden
 * @property int|null $penilai_user_id
 * @property string|null $slot
 * @property array<string, mixed> $jawaban
 * @property list<string> $urutan
 * @property int $progres
 * @property Carbon|null $mulai_at
 * @property Carbon|null $selesai_at
 * @property int|null $durasi_detik
 * @property StatusLembarPotensi $status
 * @property string $sumber
 * @property string|null $device
 */
class PotensiLembar extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_lembar';

    protected $fillable = ['unit_id', 'sesi_id', 'santri_id', 'kelas_id', 'responden', 'penilai_user_id', 'slot', 'jawaban', 'urutan', 'progres', 'mulai_at', 'selesai_at', 'durasi_detik', 'status', 'sumber', 'device'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'sesi_id' => 'integer',
            'santri_id' => 'integer',
            'kelas_id' => 'integer',
            'responden' => RespondenPotensi::class,
            'penilai_user_id' => 'integer',
            'jawaban' => 'array',
            'urutan' => 'array',
            'progres' => 'integer',
            'mulai_at' => 'datetime',
            'selesai_at' => 'datetime',
            'durasi_detik' => 'integer',
            'status' => StatusLembarPotensi::class,
        ];
    }

    /** Santri hanya punya satu slot; angket pengamat (wali/guru) satu slot per pengisi. */
    public static function buatSlot(int $sesiId, int $santriId, RespondenPotensi $responden, ?int $penilaiId): string
    {
        return "{$sesiId}-{$santriId}-{$responden->value}-".($responden === RespondenPotensi::Santri ? 0 : (int) $penilaiId);
    }

    /** @return HasOne<PotensiHasil, $this> */
    public function hasil(): HasOne
    {
        return $this->hasOne(PotensiHasil::class, 'lembar_id')->withoutGlobalScope('unit');
    }

    /** @return BelongsTo<PotensiSesi, $this> */
    public function sesi(): BelongsTo
    {
        return $this->belongsTo(PotensiSesi::class, 'sesi_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id')->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function penilai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penilai_user_id');
    }
}
