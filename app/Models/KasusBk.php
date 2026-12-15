<?php

namespace App\Models;

use App\Enums\KategoriKasus;
use App\Enums\StatusKasus;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Kasus BK & rujukan (SPEC §6.7). Ringkasan bersifat umum; isi sesi konseling disimpan terpisah (terenkripsi).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property string $judul
 * @property KategoriKasus $kategori
 * @property StatusKasus $status
 * @property Carbon $tanggal_buka
 * @property Carbon|null $tanggal_tutup
 * @property string|null $ringkasan
 * @property string|null $rujukan_ke
 * @property string $sumber
 * @property int|null $sumber_id
 * @property int|null $penanggung_jawab_id
 * @property-read Santri $santri
 * @property-read User|null $penanggungJawab
 */
class KasusBk extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'kasus_bk';

    protected $fillable = ['unit_id', 'santri_id', 'judul', 'kategori', 'status', 'tanggal_buka', 'tanggal_tutup', 'ringkasan', 'rujukan_ke', 'sumber', 'sumber_id', 'penanggung_jawab_id'];

    protected function casts(): array
    {
        return ['kategori' => KategoriKasus::class, 'status' => StatusKasus::class, 'tanggal_buka' => 'date', 'tanggal_tutup' => 'date'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<User, $this> */
    public function penanggungJawab(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penanggung_jawab_id');
    }

    /** @return HasMany<Konseling, $this> */
    public function konseling(): HasMany
    {
        return $this->hasMany(Konseling::class);
    }
}
