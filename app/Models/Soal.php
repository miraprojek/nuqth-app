<?php

namespace App\Models;

use App\Enums\BahasaPengantar;
use App\Enums\JenisSoal;
use App\Enums\Kesulitan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Butir bank soal (SPEC §6.3): PG, PG kompleks, isian, esai, menjodohkan; teks Arab RTL & rumus `$…$`.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $mapel_id
 * @property int|null $pegawai_id
 * @property JenisSoal $jenis
 * @property string $pertanyaan
 * @property BahasaPengantar $bahasa
 * @property string|null $bab
 * @property Kesulitan $kesulitan
 * @property list<string>|null $kunci
 * @property string|null $pembahasan
 * @property string|null $indeks_kesukaran
 * @property string|null $daya_beda
 * @property int $jumlah_dipakai
 * @property bool $is_aktif
 * @property int|null $created_by
 * @property-read Mapel $mapel
 * @property-read Pegawai|null $pembuat
 * @property-read Collection<int, SoalOpsi> $opsi
 */
class Soal extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'soal';

    public const KOLOM = ['unit_id', 'mapel_id', 'jenis', 'pertanyaan', 'bahasa', 'bab', 'kesulitan', 'kunci', 'pembahasan', 'is_aktif'];

    protected $fillable = [...self::KOLOM, 'pegawai_id', 'indeks_kesukaran', 'daya_beda', 'jumlah_dipakai'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisSoal::class,
            'bahasa' => BahasaPengantar::class,
            'kesulitan' => Kesulitan::class,
            'kunci' => 'array',
            'indeks_kesukaran' => 'decimal:3',
            'daya_beda' => 'decimal:3',
            'jumlah_dipakai' => 'integer',
            'is_aktif' => 'boolean',
        ];
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id')->withoutGlobalScopes();
    }

    /** @return HasMany<SoalOpsi, $this> */
    public function opsi(): HasMany
    {
        return $this->hasMany(SoalOpsi::class)->orderBy('urutan');
    }
}
