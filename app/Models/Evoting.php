<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pemilihan elektronik: satu pemilih satu suara, rahasia (D-098). Kunci HMAC dihapus saat dihitung.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property array<string, mixed>|null $cakupan
 * @property string $judul
 * @property string|null $deskripsi
 * @property Carbon|null $mulai
 * @property Carbon|null $selesai
 * @property StatusLayanan $status
 * @property string|null $rahasia
 * @property array<int|string, mixed>|null $hasil
 * @property Carbon|null $dihitung_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Evoting extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'evoting';

    protected $fillable = ['unit_id', 'judul', 'deskripsi', 'mulai', 'selesai', 'cakupan', 'status', 'rahasia', 'hasil', 'dihitung_pada'];

    protected $hidden = ['rahasia'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai' => 'datetime', 'selesai' => 'datetime', 'cakupan' => 'array', 'status' => StatusLayanan::class, 'rahasia' => 'encrypted', 'hasil' => 'array', 'dihitung_pada' => 'datetime'];
    }

    /** @return HasMany<EvotingKandidat, $this> */
    public function kandidat(): HasMany
    {
        return $this->hasMany(EvotingKandidat::class, 'evoting_id');
    }

    /** @return HasMany<EvotingPemilih, $this> */
    public function pemilih(): HasMany
    {
        return $this->hasMany(EvotingPemilih::class, 'evoting_id');
    }
}
