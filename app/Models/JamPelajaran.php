<?php

namespace App\Models;

use App\Enums\ProfilJam;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Jam pelajaran per unit & profil pagi/sore/malam (SPEC §6.1, §7.3). Waktu "HH:MM:SS".
 *
 * @property int $id
 * @property int $unit_id
 * @property ProfilJam $profil
 * @property int $urutan
 * @property string $mulai
 * @property string $selesai
 * @property bool $is_istirahat
 * @property-read Unit $unit
 */
class JamPelajaran extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'jam_pelajaran';

    public const KOLOM = ['unit_id', 'profil', 'urutan', 'mulai', 'selesai', 'is_istirahat'];

    protected $fillable = self::KOLOM;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'profil' => ProfilJam::class,
            'urutan' => 'integer',
            'is_istirahat' => 'boolean',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Mis. "Jam 1 (07.00–07.40)". */
    public function label(): string
    {
        $mulai = str_replace(':', '.', substr($this->mulai, 0, 5));
        $selesai = str_replace(':', '.', substr($this->selesai, 0, 5));

        return ($this->is_istirahat ? 'Istirahat' : "Jam {$this->urutan}")." ({$mulai}–{$selesai})";
    }
}
