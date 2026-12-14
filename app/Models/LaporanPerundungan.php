<?php

namespace App\Models;

use App\Enums\JenisPerundungan;
use App\Enums\ModeLaporan;
use App\Enums\StatusLaporanPerundungan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Laporan perundungan (BSAN). Mode anonim tidak menyimpan identitas pelapor; mode rahasia menyimpan
 * identitas terenkripsi yang hanya terlihat oleh penanganan (konselor/wakil kesiswaan/mudir).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode_lacak
 * @property ModeLaporan $mode
 * @property string|null $pelapor_nama
 * @property string|null $pelapor_kontak
 * @property JenisPerundungan $jenis
 * @property string|null $lokasi
 * @property Carbon|null $tanggal_kejadian
 * @property string $korban
 * @property string|null $terlapor
 * @property string $uraian
 * @property StatusLaporanPerundungan $status
 * @property string|null $tanggapan
 * @property int|null $kasus_bk_id
 * @property int|null $ditangani_oleh
 * @property-read KasusBk|null $kasus
 */
class LaporanPerundungan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'laporan_perundungan';

    protected $fillable = ['unit_id', 'kode_lacak', 'mode', 'pelapor_nama', 'pelapor_kontak', 'jenis', 'lokasi', 'tanggal_kejadian', 'korban', 'terlapor', 'uraian', 'status', 'tanggapan', 'kasus_bk_id', 'ditangani_oleh'];

    protected $hidden = ['pelapor_nama', 'pelapor_kontak', 'korban', 'terlapor', 'uraian', 'tanggapan'];

    protected function casts(): array
    {
        return [
            'mode' => ModeLaporan::class,
            'jenis' => JenisPerundungan::class,
            'status' => StatusLaporanPerundungan::class,
            'tanggal_kejadian' => 'date',
            'pelapor_nama' => 'encrypted',
            'pelapor_kontak' => 'encrypted',
            'korban' => 'encrypted',
            'terlapor' => 'encrypted',
            'uraian' => 'encrypted',
            'tanggapan' => 'encrypted',
        ];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<KasusBk, $this> */
    public function kasus(): BelongsTo
    {
        return $this->belongsTo(KasusBk::class, 'kasus_bk_id')->withoutGlobalScopes(['unit', 'kelas']);
    }
}
