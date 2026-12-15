<?php

namespace App\Models;

use App\Enums\TindakanDisiplin;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ambang poin bersih → tindakan otomatis (SPEC §6.7). unit_id null = semua unit; baris unit mengalahkan
 * baris global dengan poin yang sama.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int $poin_minimal
 * @property TindakanDisiplin $tindakan
 * @property string $label
 * @property bool $is_aktif
 */
class AmbangPoin extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ambang_poin';

    protected $fillable = ['unit_id', 'poin_minimal', 'tindakan', 'label', 'is_aktif'];

    public const BAWAAN = [
        ['poin_minimal' => 25, 'tindakan' => 'teguran_lisan', 'label' => 'Teguran lisan oleh wali kelas/musyrif'],
        ['poin_minimal' => 50, 'tindakan' => 'teguran_tertulis', 'label' => 'Teguran tertulis (surat peringatan 1)'],
        ['poin_minimal' => 75, 'tindakan' => 'surat_panggilan', 'label' => 'Pemanggilan wali santri'],
        ['poin_minimal' => 100, 'tindakan' => 'skorsing', 'label' => 'Sidang disiplin & rekomendasi skorsing'],
    ];

    protected function casts(): array
    {
        return ['tindakan' => TindakanDisiplin::class, 'is_aktif' => 'boolean', 'poin_minimal' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }
}
