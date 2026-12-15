<?php

namespace App\Models;

use App\Enums\Semester;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tahun ajaran per unit (SPEC §6.1, §7.1). Hanya satu aktif per unit (D-018).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $nama
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property Semester $semester_aktif
 * @property bool $is_aktif
 * @property Carbon|null $ditutup_pada
 * @property-read Unit $unit
 */
class TahunAjaran extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tahun_ajaran';

    protected $fillable = ['unit_id', 'nama', 'mulai', 'selesai', 'semester_aktif', 'is_aktif', 'ditutup_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mulai' => 'date',
            'selesai' => 'date',
            'semester_aktif' => Semester::class,
            'is_aktif' => 'boolean',
            'ditutup_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function isDitutup(): bool
    {
        return $this->ditutup_pada !== null;
    }

    /** Mis. "2026/2027 — Ganjil". */
    public function labelLengkap(): string
    {
        return "{$this->nama} — {$this->semester_aktif->getLabel()}";
    }
}
