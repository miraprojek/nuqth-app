<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use App\Support\Nik;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Santri (SPEC §6.1 Data Santri, §7.2). NIK & catatan kesehatan dienkripsi (SPEC §14).
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $user_id
 * @property int $unit_id
 * @property string $nis
 * @property string|null $nisn
 * @property string|null $nik
 * @property string|null $nik_hash
 * @property string $nama
 * @property string|null $nama_panggilan
 * @property string|null $nama_arab
 * @property string|null $agama
 * @property string|null $status_keluarga
 * @property JenisKelamin $jk
 * @property string|null $tempat_lahir
 * @property Carbon|null $tanggal_lahir
 * @property int|null $anak_ke
 * @property string|null $alamat
 * @property string|null $desa
 * @property string|null $kecamatan
 * @property string|null $kabupaten
 * @property string|null $provinsi
 * @property string|null $kode_pos
 * @property string|null $asal_sekolah
 * @property StatusSantri $status
 * @property Carbon|null $tanggal_masuk
 * @property Carbon|null $tanggal_keluar
 * @property int|null $kelas_id
 * @property int $kode_unik_bayar
 * @property string|null $catatan_kesehatan_terbatas
 * @property string|null $foto
 * @property-read Unit $unit
 * @property-read Kelas|null $kelas
 */
class Santri extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'santri';

    /** Biodata yang diubah lewat Action (urutan = urutan audit). NIK & catatan kesehatan ditangani terpisah. */
    public const KOLOM = [
        'unit_id', 'nis', 'nisn', 'nama', 'nama_panggilan', 'jk', 'tempat_lahir', 'tanggal_lahir', 'anak_ke',
        'alamat', 'desa', 'kecamatan', 'kabupaten', 'provinsi', 'kode_pos', 'asal_sekolah', 'tanggal_masuk', 'foto',
    ];

    protected $fillable = [
        ...self::KOLOM, 'uuid', 'user_id', 'nik', 'status', 'tanggal_keluar', 'kelas_id',
        'kode_unik_bayar', 'catatan_kesehatan_terbatas', 'nama_arab', 'agama', 'status_keluarga',
    ];

    protected $hidden = ['nik', 'nik_hash', 'catatan_kesehatan_terbatas'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jk' => JenisKelamin::class,
            'status' => StatusSantri::class,
            'tanggal_lahir' => 'date',
            'tanggal_masuk' => 'date',
            'tanggal_keluar' => 'date',
            'nik' => 'encrypted',
            'catatan_kesehatan_terbatas' => 'encrypted',
            'anak_ke' => 'integer',
            'kode_unik_bayar' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Santri $santri): void {
            $santri->uuid ??= (string) Str::uuid();
            $santri->kode_unik_bayar ??= random_int(1, 99);
        });

        static::saving(function (Santri $santri): void {
            if ($santri->isDirty('nik')) {
                $santri->nik_hash = Nik::hash($santri->nik);
            }
        });

        // Cakupan unit (menimpa TerikatUnit): santri unit sendiri + peserta rombel kedua di unit itu (D-135).
        // Izin tulis tetap mengikuti unit asal lewat CakupanUnit di tiap Action.
        static::addGlobalScope('unit', function (Builder $query): void {
            $ids = AksesUnit::idsTerbatasSaatIni();

            if ($ids !== null) {
                $query->where(fn (Builder $q) => $q
                    ->whereIn($q->getModel()->qualifyColumn('unit_id'), $ids)
                    ->orWhereHas('rombelAktif', fn (Builder $r) => $r->whereIn('kelas_id', Kelas::query()->withoutGlobalScopes()->whereIn('unit_id', $ids)->select('id'))));
            }
        });

        // Cakupan kelas untuk ustadz/wali kelas (AksesKelas).
        static::addGlobalScope('kelas', function (Builder $query): void {
            $ids = AksesKelas::idsTerbatasSaatIni();

            if ($ids !== null) {
                AnggotaRombel::saring($query, $ids);
            }
        });
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Wali, $this> */
    public function wali(): BelongsToMany
    {
        return $this->belongsToMany(Wali::class, 'santri_wali')
            ->withPivot(['hubungan', 'is_utama', 'boleh_terima_notif'])
            ->withTimestamps();
    }

    /** @return HasMany<KelasSantri, $this> */
    public function riwayatKelas(): HasMany
    {
        return $this->hasMany(KelasSantri::class)->orderBy('mulai')->orderBy('id');
    }

    /**
     * Rombel aktif: paling banyak satu pondok dan satu formal (D-135).
     *
     * @return HasMany<KelasSantri, $this>
     */
    public function rombelAktif(): HasMany
    {
        return $this->hasMany(KelasSantri::class)->where('status', StatusKelasSantri::Aktif->value)->orderByDesc('tipe_rombel');
    }

    /**
     * Peserta rombel tertentu (rombel utama atau rombel kedua).
     *
     * @param  Builder<self>  $query
     * @param  int|list<int>  $kelas
     */
    public function scopeAnggotaRombel(Builder $query, int|array $kelas): void
    {
        AnggotaRombel::saring($query, (array) $kelas);
    }

    /** @return HasMany<MutasiSantri, $this> */
    public function mutasi(): HasMany
    {
        return $this->hasMany(MutasiSantri::class)->orderBy('tanggal')->orderBy('id');
    }

    /** @return HasOne<TahfidzCapaian, $this> */
    public function capaianTahfidz(): HasOne
    {
        return $this->hasOne(TahfidzCapaian::class);
    }

    /** @return HasMany<KamarPenghuni, $this> */
    public function penghunianKamar(): HasMany
    {
        return $this->hasMany(KamarPenghuni::class);
    }

    /** @return HasMany<HalaqahAnggota, $this> */
    public function keanggotaanHalaqah(): HasMany
    {
        return $this->hasMany(HalaqahAnggota::class);
    }

    public function nikSamar(): ?string
    {
        return Nik::samarkan($this->nik);
    }

    public function isAktif(): bool
    {
        return $this->status === StatusSantri::Aktif;
    }

    /** Isi QR kartu santri; dipakai juga untuk pindai di fase berikutnya. */
    public function isiQr(): string
    {
        return 'NUQTH:S:'.$this->uuid;
    }
}
