<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use App\Support\Cbt\AksesBank;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Wadah soal CBT (Tahap 12C-1, D-146). Terlihat oleh pemilik, pengampu mapelnya, dan staf kurikulum.
 * `updated_at` (mikrodetik) menjadi versi cache paket soal; `dikunci_pada` terisi saat peserta pertama mulai.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $mapel_id
 * @property int|null $pegawai_id
 * @property string $nama
 * @property int|null $tingkat
 * @property bool $is_aktif
 * @property Carbon|null $dikunci_pada
 * @property Carbon $updated_at
 * @property-read Mapel $mapel
 * @property-read Unit $unit
 * @property-read Pegawai|null $pemilik
 * @property-read Collection<int, Soal> $soal
 * @property-read Collection<int, Ujian> $jadwal
 * @property-read int|null $soal_count
 */
class BankSoal extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'bank_soal';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['unit_id', 'mapel_id', 'pegawai_id', 'nama', 'tingkat', 'is_aktif', 'dikunci_pada'];

    protected $attributes = ['is_aktif' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tingkat' => 'integer', 'is_aktif' => 'boolean', 'dikunci_pada' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('akses', fn (Builder $query) => AksesBank::saringSaatIni($query));
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pemilik(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id')->withoutGlobalScopes();
    }

    /** @return HasMany<Soal, $this> */
    public function soal(): HasMany
    {
        return $this->hasMany(Soal::class)->withoutGlobalScope('unit')->orderBy('nomor')->orderBy('id');
    }

    /** @return HasMany<Ujian, $this> */
    public function jadwal(): HasMany
    {
        return $this->hasMany(Ujian::class)->withoutGlobalScope('unit');
    }

    /** @return HasMany<SoalGambar, $this> */
    public function gambar(): HasMany
    {
        return $this->hasMany(SoalGambar::class);
    }

    public function terkunci(): bool
    {
        return $this->dikunci_pada !== null;
    }
}
