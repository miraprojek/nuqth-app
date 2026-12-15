<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Pengumuman bertarget (peran/unit/kelas/wali) dengan jadwal tayang (SPEC §6.12).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $judul
 * @property string $isi
 * @property array<string, mixed> $target
 * @property list<string> $kanal
 * @property Carbon|null $tayang_mulai
 * @property Carbon|null $tayang_selesai
 * @property StatusLayanan $status
 * @property string $status_wa
 * @property int $jumlah_penerima
 * @property bool $tampil_layar
 * @property Carbon|null $dikirim_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Pengumuman extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'pengumuman';

    protected $fillable = ['unit_id', 'judul', 'isi', 'target', 'kanal', 'tayang_mulai', 'tayang_selesai', 'status', 'status_wa', 'jumlah_penerima', 'tampil_layar', 'dikirim_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['target' => 'array', 'kanal' => 'array', 'tayang_mulai' => 'datetime', 'tayang_selesai' => 'datetime', 'status' => StatusLayanan::class, 'jumlah_penerima' => 'integer', 'tampil_layar' => 'boolean', 'dikirim_pada' => 'datetime'];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
