<?php

namespace App\Models;

use App\Enums\JenisOrang;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\MilikOrang;
use Illuminate\Database\Eloquent\Model;

/**
 * Embedding wajah (descriptor 128 angka dari browser), BUKAN foto (SPEC §3, §7.3).
 * Disimpan terenkripsi dan dihapus PERMANEN saat persetujuan dicabut / wajah dihapus (D-041):
 * sengaja tanpa SoftDeletes.
 *
 * @property int $id
 * @property JenisOrang $person_type
 * @property int $person_id
 * @property int|null $unit_id
 * @property list<float> $vector
 * @property string $model
 */
class FaceEmbedding extends Model
{
    use HasPembuat, MilikOrang;

    protected $table = 'face_embeddings';

    protected $fillable = ['person_type', 'person_id', 'unit_id', 'vector', 'model'];

    /** Jangan pernah ikut terserialisasi ke API/MCP/log. */
    protected $hidden = ['vector'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['person_type' => JenisOrang::class, 'vector' => 'encrypted:array'];
    }

    protected static function awalanOrang(): string
    {
        return 'person';
    }
}
