<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Instrumen supervisi akademik: butir berbobot, skor 1–4 (SPEC §6.8).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property string $jenis
 * @property list<array{kode: string, aspek: string, bobot: int}> $butir
 * @property bool $is_aktif
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SupervisiInstrumen extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'supervisi_instrumen';

    protected $fillable = ['unit_id', 'nama', 'jenis', 'butir', 'is_aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['butir' => 'array', 'is_aktif' => 'boolean'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }
}
