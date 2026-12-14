<?php

namespace App\Models;

use App\Enums\JenisKonseling;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Sesi konseling individu/kelompok (SPEC §6.7). `catatan` & `tindak_lanjut` dienkripsi (SPEC §14) dan
 * disembunyikan dari serialisasi; dibuka hanya lewat Action BukaCatatanKonseling (R3, konselor & mudir, D-068).
 *
 * @property int $id
 * @property int $unit_id
 * @property JenisKonseling $jenis
 * @property int|null $kasus_bk_id
 * @property Carbon $waktu
 * @property string $topik
 * @property string $catatan
 * @property string|null $tindak_lanjut
 * @property int|null $konselor_id
 * @property-read KasusBk|null $kasus
 * @property-read User|null $konselor
 */
class Konseling extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'konseling';

    protected $fillable = ['unit_id', 'jenis', 'kasus_bk_id', 'waktu', 'topik', 'catatan', 'tindak_lanjut', 'konselor_id'];

    protected $hidden = ['catatan', 'tindak_lanjut'];

    protected function casts(): array
    {
        return ['jenis' => JenisKonseling::class, 'waktu' => 'datetime', 'catatan' => 'encrypted', 'tindak_lanjut' => 'encrypted'];
    }

    /** @return BelongsToMany<Santri, $this> */
    public function santri(): BelongsToMany
    {
        return $this->belongsToMany(Santri::class, 'konseling_peserta')->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<KasusBk, $this> */
    public function kasus(): BelongsTo
    {
        return $this->belongsTo(KasusBk::class, 'kasus_bk_id')->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<User, $this> */
    public function konselor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'konselor_id');
    }
}
