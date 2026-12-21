<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Butir materi pokok / capaian pembelajaran sebuah silabus. Soft delete: dirujuk jurnal & rencana ajar.
 *
 * @property int $id
 * @property int $silabus_id
 * @property int|null $semester
 * @property int $urutan
 * @property string|null $cabang_ilmu
 * @property string $materi
 * @property-read Silabus $silabus
 */
class SilabusButir extends Model
{
    use SoftDeletes;

    protected $table = 'silabus_butir';

    protected $fillable = ['silabus_id', 'semester', 'urutan', 'cabang_ilmu', 'materi'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['silabus_id' => 'integer', 'semester' => 'integer', 'urutan' => 'integer'];
    }

    /** @return BelongsTo<Silabus, $this> */
    public function silabus(): BelongsTo
    {
        return $this->belongsTo(Silabus::class)->withoutGlobalScopes();
    }
}
