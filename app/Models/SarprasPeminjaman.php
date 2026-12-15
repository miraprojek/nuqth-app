<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Peminjaman ruang/barang.
 *
 * @property int $id
 * @property int $peminjam_id
 * @property int|null $ruang_id
 * @property int|null $inventaris_id
 * @property int $jumlah
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property string $keperluan
 * @property StatusLayanan $status
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property string|null $catatan
 * @property Carbon|null $dikembalikan_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SarprasPeminjaman extends Model
{
    use HasPembuat;

    protected $table = 'sarpras_peminjaman';

    protected $fillable = ['peminjam_id', 'ruang_id', 'inventaris_id', 'jumlah', 'mulai', 'selesai', 'keperluan', 'status', 'diputuskan_oleh', 'diputuskan_pada', 'catatan', 'dikembalikan_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'mulai' => 'datetime', 'selesai' => 'datetime', 'status' => StatusLayanan::class, 'diputuskan_pada' => 'datetime', 'dikembalikan_pada' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function peminjam(): BelongsTo
    {
        return $this->belongsTo(User::class, 'peminjam_id');
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'ruang_id');
    }

    /** @return BelongsTo<Inventaris, $this> */
    public function inventaris(): BelongsTo
    {
        return $this->belongsTo(Inventaris::class, 'inventaris_id');
    }
}
