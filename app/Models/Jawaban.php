<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jawaban peserta per butir. `jawaban` JSON: PG = id opsi, PG kompleks = [id…], isian/esai = teks,
 * menjodohkan = {id_kiri: id_kanan}.
 *
 * @property int $id
 * @property int $ujian_peserta_id
 * @property int $soal_id
 * @property mixed $jawaban
 * @property bool $ragu
 * @property bool|null $is_benar
 * @property string|null $skor
 * @property string|null $umpan_balik
 * @property string|null $skor_maks
 * @property string|null $skor_saran hanya saran; skor resmi tetap kolom skor
 * @property string|null $sumber_saran kata_kunci|ai
 * @property string|null $alasan_saran
 * @property int|null $dikoreksi_oleh
 * @property Carbon|null $dikoreksi_pada
 * @property Carbon $updated_at
 * @property-read UjianPeserta $peserta
 * @property-read Soal $soal
 */
class Jawaban extends Model
{
    protected $table = 'jawaban';

    protected $fillable = ['ujian_peserta_id', 'soal_id', 'jawaban', 'ragu', 'is_benar', 'skor', 'umpan_balik', 'dikoreksi_oleh', 'dikoreksi_pada', 'skor_maks', 'skor_saran', 'sumber_saran', 'alasan_saran'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jawaban' => 'json',
            'ragu' => 'boolean',
            'is_benar' => 'boolean',
            'skor' => 'decimal:2',
            'dikoreksi_pada' => 'datetime',
            'skor_maks' => 'decimal:2',
            'skor_saran' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<UjianPeserta, $this> */
    public function peserta(): BelongsTo
    {
        return $this->belongsTo(UjianPeserta::class, 'ujian_peserta_id');
    }

    /** @return BelongsTo<Soal, $this> */
    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class)->withoutGlobalScopes()->withTrashed();
    }
}
