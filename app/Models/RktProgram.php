<?php

namespace App\Models;

use App\Enums\StatusRkt;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Program Rencana Kerja Tahunan: PJ, anggaran, progres (SPEC §6.9).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int $tahun
 * @property string $bidang
 * @property string $nama
 * @property string|null $indikator
 * @property int|null $pj_user_id
 * @property int $anggaran
 * @property int $realisasi
 * @property Carbon|null $mulai
 * @property Carbon|null $selesai
 * @property int $progres
 * @property StatusRkt $status
 * @property string|null $catatan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RktProgram extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'rkt_program';

    protected $fillable = ['unit_id', 'tahun', 'bidang', 'nama', 'indikator', 'pj_user_id', 'anggaran', 'realisasi', 'mulai', 'selesai', 'progres', 'status', 'catatan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mulai' => 'date', 'selesai' => 'date', 'status' => StatusRkt::class, 'anggaran' => 'integer', 'realisasi' => 'integer', 'progres' => 'integer', 'tahun' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<User, $this> */
    public function pj(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pj_user_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
