<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Enums\JenisPegawai;
use App\Enums\StatusKepegawaian;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use App\Support\Nik;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pegawai: ustadz & tendik (SPEC §7.2). Selalu terhubung ke akun (users).
 * NIK & rekening dienkripsi (SPEC §14).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $unit_id
 * @property string|null $niy
 * @property string|null $nuptk
 * @property JenisPegawai $jenis
 * @property StatusKepegawaian $status_kepegawaian
 * @property Carbon|null $tmt
 * @property JenisKelamin|null $jk
 * @property string|null $tempat_lahir
 * @property Carbon|null $tanggal_lahir
 * @property string|null $pendidikan_terakhir
 * @property string|null $alamat
 * @property string|null $asal_daerah
 * @property string|null $nik
 * @property string|null $nik_hash
 * @property array{bank?: string, nomor?: string, atas_nama?: string}|null $rekening
 * @property string|null $foto
 * @property bool $is_aktif
 * @property-read User $user
 * @property-read Unit|null $unit
 */
class Pegawai extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'pegawai';

    /** Kolom biasa yang diubah lewat Action (urutan = urutan audit). NIK & rekening ditangani terpisah. */
    public const KOLOM = [
        'unit_id', 'niy', 'nuptk', 'jenis', 'status_kepegawaian', 'tmt', 'jk', 'tempat_lahir',
        'tanggal_lahir', 'pendidikan_terakhir', 'alamat', 'asal_daerah', 'foto',
    ];

    protected $fillable = [...self::KOLOM, 'user_id', 'nik', 'rekening', 'is_aktif'];

    protected $hidden = ['nik', 'nik_hash', 'rekening'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisPegawai::class,
            'status_kepegawaian' => StatusKepegawaian::class,
            'jk' => JenisKelamin::class,
            'tmt' => 'date',
            'tanggal_lahir' => 'date',
            'nik' => 'encrypted',
            'rekening' => 'encrypted:array',
            'is_aktif' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Pegawai $pegawai): void {
            if ($pegawai->isDirty('nik')) {
                $pegawai->nik_hash = Nik::hash($pegawai->nik);
            }
        });
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<MapelKelas, $this> */
    public function pengampu(): HasMany
    {
        return $this->hasMany(MapelKelas::class);
    }

    /** @return HasMany<Kelas, $this> */
    public function kelasPerwalian(): HasMany
    {
        return $this->hasMany(Kelas::class, 'wali_kelas_id');
    }

    public function nama(): string
    {
        return $this->user->name;
    }

    /** Nomor rekening tersamar, mis. "BSI ******6789". */
    public function rekeningSamar(): ?string
    {
        $rekening = $this->rekening;

        if (! is_array($rekening) || ($rekening['nomor'] ?? '') === '') {
            return null;
        }

        return trim(($rekening['bank'] ?? '').' '.Nik::samarkan((string) $rekening['nomor']));
    }
}
