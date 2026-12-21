<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Catatan kejadian sesi CBT untuk pengawas: masuk, pindah tab, jeda, lanjut, reset, selesai, waktu habis.
 *
 * @property int $id
 * @property int $ujian_peserta_id
 * @property string $jenis
 * @property string|null $keterangan
 * @property Carbon $pada
 * @property int|null $created_by
 */
class UjianKejadian extends Model
{
    protected $table = 'ujian_kejadian';

    protected $fillable = ['ujian_peserta_id', 'jenis', 'keterangan', 'pada', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['pada' => 'datetime'];
    }

    /** @return BelongsTo<UjianPeserta, $this> */
    public function peserta(): BelongsTo
    {
        return $this->belongsTo(UjianPeserta::class, 'ujian_peserta_id');
    }

    public function label(): string
    {
        return match ($this->jenis) {
            'masuk' => 'Masuk',
            'pindah_tab' => 'Meninggalkan layar ujian',
            'jeda' => 'Dijeda pengawas',
            'lanjut' => 'Dilanjutkan pengawas',
            'reset' => 'Login direset pengawas',
            'selesai' => 'Menyelesaikan ujian',
            'waktu_habis' => 'Waktu habis',
            'tambah_waktu' => 'Waktu ditambah',
            'tab' => 'Pindah tab',
            'blur' => 'Meninggalkan jendela ujian',
            'fullscreen' => 'Keluar layar penuh',
            'dikick' => 'Dikumpulkan paksa (batas pelanggaran)',
            'pindah_perangkat' => 'Pindah perangkat',
            'kunci' => 'Dikunci pengawas',
            'buka' => 'Dibuka pengawas',
            'hapus_peringatan' => 'Peringatan dihapus pengawas',
            'dikumpulkan_pengawas' => 'Dikumpulkan pengawas',
            default => $this->jenis,
        };
    }
}
