<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Enums\KegiatanAlumni;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Data alumni; tampil di direktori hanya bila opt-in. Token tracer disimpan sebagai hash.
 *
 * @property int $id
 * @property int|null $santri_id
 * @property int|null $user_id
 * @property int|null $unit_id
 * @property string $nama
 * @property int $angkatan tahun lulus
 * @property string|null $no_induk
 * @property JenisKelamin|null $jenis_kelamin
 * @property int|null $angkatan_ke
 * @property string|null $nama_angkatan
 * @property int|null $tahun_masuk
 * @property list<string>|null $jalur
 * @property string|null $alamat
 * @property Carbon|null $dikonversi_pada
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $kota
 * @property KegiatanAlumni|null $kegiatan
 * @property string|null $instansi
 * @property bool $tampil_direktori
 * @property string|null $tracer_token_hash
 * @property Carbon|null $tracer_token_kedaluwarsa
 * @property Carbon|null $tracer_dikirim_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Alumni extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'alumni';

    protected $fillable = ['santri_id', 'user_id', 'unit_id', 'nama', 'angkatan', 'phone', 'email', 'kota', 'kegiatan', 'instansi', 'tampil_direktori', 'tracer_token_hash', 'tracer_token_kedaluwarsa', 'tracer_dikirim_pada',
        'no_induk', 'jenis_kelamin', 'angkatan_ke', 'nama_angkatan', 'tahun_masuk', 'jalur', 'alamat', 'dikonversi_pada'];

    protected $hidden = ['tracer_token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['angkatan' => 'integer', 'kegiatan' => KegiatanAlumni::class, 'tampil_direktori' => 'boolean', 'tracer_token_kedaluwarsa' => 'datetime', 'tracer_dikirim_pada' => 'datetime',
            'jenis_kelamin' => JenisKelamin::class, 'angkatan_ke' => 'integer', 'tahun_masuk' => 'integer', 'jalur' => 'array', 'dikonversi_pada' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes(['unit']); // pemilik di Portal tidak bertugas di unit
    }

    /** @return HasMany<TracerStudy, $this> */
    public function riwayat(): HasMany
    {
        return $this->hasMany(TracerStudy::class, 'alumni_id')->orderByDesc('mulai');
    }

    /** @return HasMany<AlumniBerkas, $this> */
    public function berkas(): HasMany
    {
        return $this->hasMany(AlumniBerkas::class, 'alumni_id');
    }

    /** @return HasMany<TracerRespon, $this> */
    public function respon(): HasMany
    {
        return $this->hasMany(TracerRespon::class, 'alumni_id');
    }
}
