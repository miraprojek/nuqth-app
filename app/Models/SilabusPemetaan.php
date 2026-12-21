<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemetaan kelas intensif → silabus sumber, per semester (Tahap 12B, D-140).
 * Mis. 6 Int Semester 1 → seluruh silabus Kelas V. `semester_sumber` null = Ganjil + Genap.
 *
 * @property int $id
 * @property int $mapel_id
 * @property string $tahun_ajaran
 * @property int $tingkat
 * @property int $semester
 * @property int $silabus_id
 * @property int|null $semester_sumber
 * @property int $urutan
 * @property string|null $catatan
 * @property-read Silabus $silabus
 */
class SilabusPemetaan extends Model
{
    protected $table = 'silabus_pemetaan';

    protected $fillable = ['mapel_id', 'tahun_ajaran', 'tingkat', 'semester', 'silabus_id', 'semester_sumber', 'urutan', 'catatan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['mapel_id' => 'integer', 'tingkat' => 'integer', 'semester' => 'integer', 'silabus_id' => 'integer', 'semester_sumber' => 'integer', 'urutan' => 'integer'];
    }

    /** @return BelongsTo<Silabus, $this> */
    public function silabus(): BelongsTo
    {
        return $this->belongsTo(Silabus::class)->withoutGlobalScopes();
    }
}
