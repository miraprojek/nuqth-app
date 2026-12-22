<?php

namespace App\Models;

use App\Enums\PredikatSikap;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Enums\TemplateRapor;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Rapor santri per semester (SPEC §6.6, §7.3). `data` = potret nilai & kehadiran saat difinalkan,
 * sehingga rapor terbit tidak berubah bila nilai dibuka kuncinya kemudian.
 *
 * @property int $id
 * @property int $santri_id
 * @property int $kelas_id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property TemplateRapor $template
 * @property StatusRapor $status
 * @property string|null $nomor
 * @property PredikatSikap|null $predikat_sikap
 * @property string|null $sikap
 * @property string|null $catatan_wali_kelas
 * @property array<string, mixed>|null $data
 * @property array<string, string|null>|null $kepribadian
 * @property array<string, string|null>|null $catatan_bahasa
 * @property array<string, string>|null $capaian
 * @property list<array<string, string|null>>|null $kokurikuler
 * @property list<array<string, string|int|null>>|null $pkl
 * @property Carbon|null $asts_diterbitkan_pada
 * @property string|null $pdf_path
 * @property Carbon|null $difinalkan_pada
 * @property Carbon|null $diterbitkan_pada
 * @property-read Santri $santri
 * @property-read Kelas $kelas
 * @property-read Unit $unit
 * @property-read TahunAjaran $tahunAjaran
 */
class Rapor extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'rapor';

    protected $fillable = [
        'santri_id', 'kelas_id', 'unit_id', 'tahun_ajaran_id', 'semester', 'template', 'status', 'nomor',
        'predikat_sikap', 'sikap', 'catatan_wali_kelas', 'data', 'pdf_path',
        'difinalkan_oleh', 'difinalkan_pada', 'diterbitkan_oleh', 'diterbitkan_pada',
        'kepribadian', 'catatan_bahasa', 'capaian', 'kokurikuler', 'pkl', 'asts_diterbitkan_pada',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'template' => TemplateRapor::class,
            'status' => StatusRapor::class,
            'predikat_sikap' => PredikatSikap::class,
            'data' => 'array',
            'kepribadian' => 'array',
            'catatan_bahasa' => 'array',
            'capaian' => 'array',
            'kokurikuler' => 'array',
            'pkl' => 'array',
            'asts_diterbitkan_pada' => 'datetime',
            'difinalkan_pada' => 'datetime',
            'diterbitkan_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class)->withoutGlobalScopes();
    }

    public function terkunci(): bool
    {
        return $this->status !== StatusRapor::Draft;
    }
}
