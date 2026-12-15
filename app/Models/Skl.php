<?php

namespace App\Models;

use App\Enums\StatusSkl;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Surat Keterangan Lulus digital dengan QR verifikasi publik /verifikasi/{kode} (SPEC §6.6).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property string $nomor
 * @property string $kode_verifikasi
 * @property Carbon $tanggal_lulus
 * @property string|null $rata_rata
 * @property array<string, mixed>|null $data
 * @property StatusSkl $status
 * @property string|null $alasan_cabut
 * @property Carbon|null $dicabut_pada
 * @property Carbon $created_at
 * @property-read Santri $santri
 * @property-read Unit $unit
 * @property-read TahunAjaran $tahunAjaran
 */
class Skl extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'skl';

    protected $fillable = ['santri_id', 'unit_id', 'tahun_ajaran_id', 'nomor', 'kode_verifikasi', 'tanggal_lulus', 'rata_rata', 'data', 'status', 'alasan_cabut', 'dicabut_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_lulus' => 'date',
            'rata_rata' => 'decimal:2',
            'data' => 'array',
            'status' => StatusSkl::class,
            'dicabut_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes()->withTrashed();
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

    public function urlVerifikasi(): string
    {
        return route('verifikasi.skl', ['kode' => $this->kode_verifikasi]);
    }
}
