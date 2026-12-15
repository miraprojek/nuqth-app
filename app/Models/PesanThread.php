<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Percakapan: pribadi (1-1), grup kelas, atau grup bebas.
 *
 * @property int $id
 * @property string $jenis
 * @property string|null $judul
 * @property int|null $unit_id
 * @property int|null $kelas_id
 * @property Carbon|null $terakhir_pada
 * @property bool $dikunci
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PesanThread extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'pesan_thread';

    protected $fillable = ['jenis', 'judul', 'unit_id', 'kelas_id', 'terakhir_pada', 'dikunci'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['terakhir_pada' => 'datetime', 'dikunci' => 'boolean'];
    }

    /** @return HasMany<PesanAnggota, $this> */
    public function anggota(): HasMany
    {
        return $this->hasMany(PesanAnggota::class, 'pesan_thread_id');
    }

    /** @return HasMany<Pesan, $this> */
    public function pesan(): HasMany
    {
        return $this->hasMany(Pesan::class, 'pesan_thread_id');
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }
}
