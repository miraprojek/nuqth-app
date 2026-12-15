<?php

namespace App\Models;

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
 * @property int $angkatan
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

    protected $fillable = ['santri_id', 'user_id', 'unit_id', 'nama', 'angkatan', 'phone', 'email', 'kota', 'kegiatan', 'instansi', 'tampil_direktori', 'tracer_token_hash', 'tracer_token_kedaluwarsa', 'tracer_dikirim_pada'];

    protected $hidden = ['tracer_token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['angkatan' => 'integer', 'kegiatan' => KegiatanAlumni::class, 'tampil_direktori' => 'boolean', 'tracer_token_kedaluwarsa' => 'datetime', 'tracer_dikirim_pada' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id');
    }

    /** @return HasMany<TracerRespon, $this> */
    public function respon(): HasMany
    {
        return $this->hasMany(TracerRespon::class, 'alumni_id');
    }
}
