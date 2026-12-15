<?php

namespace App\Models;

use App\Enums\JenisPoin;
use App\Enums\TingkatPelanggaran;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Kategori pelanggaran (poin minus) & prestasi (poin plus) (SPEC §6.7 BK, §7.4 `pelanggaran_kategori`).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode
 * @property string $nama
 * @property JenisPoin $jenis
 * @property TingkatPelanggaran|null $tingkat
 * @property int $poin
 * @property bool $is_aktif
 */
class KategoriPoin extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'pelanggaran_kategori';

    public const KOLOM = ['unit_id', 'kode', 'nama', 'jenis', 'tingkat', 'poin', 'is_aktif'];

    protected $fillable = self::KOLOM;

    /** Kategori bawaan (ProductionSeeder; dapat diubah pondok). */
    public const BAWAAN = [
        ['kode' => 'P-TLT', 'nama' => 'Terlambat masuk kelas/masjid', 'jenis' => 'pelanggaran', 'tingkat' => 'ringan', 'poin' => 5],
        ['kode' => 'P-SRG', 'nama' => 'Tidak berseragam/berpakaian sesuai aturan', 'jenis' => 'pelanggaran', 'tingkat' => 'ringan', 'poin' => 5],
        ['kode' => 'P-BHS', 'nama' => 'Tidak memakai bahasa resmi pondok', 'jenis' => 'pelanggaran', 'tingkat' => 'ringan', 'poin' => 5],
        ['kode' => 'P-KBR', 'nama' => 'Tidak menjaga kebersihan kamar', 'jenis' => 'pelanggaran', 'tingkat' => 'ringan', 'poin' => 5],
        ['kode' => 'P-BLS', 'nama' => 'Bolos pelajaran/kegiatan', 'jenis' => 'pelanggaran', 'tingkat' => 'sedang', 'poin' => 15],
        ['kode' => 'P-KLR', 'nama' => 'Keluar pondok tanpa izin', 'jenis' => 'pelanggaran', 'tingkat' => 'sedang', 'poin' => 25],
        ['kode' => 'P-TLK', 'nama' => 'Terlambat kembali dari izin', 'jenis' => 'pelanggaran', 'tingkat' => 'sedang', 'poin' => 15],
        ['kode' => 'P-HP', 'nama' => 'Membawa/memakai HP tanpa izin', 'jenis' => 'pelanggaran', 'tingkat' => 'sedang', 'poin' => 20],
        ['kode' => 'P-BLY', 'nama' => 'Merundung/mengintimidasi teman', 'jenis' => 'pelanggaran', 'tingkat' => 'berat', 'poin' => 50],
        ['kode' => 'P-KLH', 'nama' => 'Berkelahi', 'jenis' => 'pelanggaran', 'tingkat' => 'berat', 'poin' => 50],
        ['kode' => 'P-RKK', 'nama' => 'Merokok', 'jenis' => 'pelanggaran', 'tingkat' => 'berat', 'poin' => 40],
        ['kode' => 'P-CRI', 'nama' => 'Mengambil barang milik orang lain', 'jenis' => 'pelanggaran', 'tingkat' => 'berat', 'poin' => 75],
        ['kode' => 'R-PDK', 'nama' => 'Juara tingkat pondok', 'jenis' => 'prestasi', 'tingkat' => null, 'poin' => 10],
        ['kode' => 'R-KAB', 'nama' => 'Juara tingkat kabupaten/kota', 'jenis' => 'prestasi', 'tingkat' => null, 'poin' => 20],
        ['kode' => 'R-PRV', 'nama' => 'Juara tingkat provinsi', 'jenis' => 'prestasi', 'tingkat' => null, 'poin' => 30],
        ['kode' => 'R-NAS', 'nama' => 'Juara tingkat nasional/internasional', 'jenis' => 'prestasi', 'tingkat' => null, 'poin' => 50],
        ['kode' => 'R-TFZ', 'nama' => "Lulus tasmi' satu juz", 'jenis' => 'prestasi', 'tingkat' => null, 'poin' => 10],
    ];

    protected function casts(): array
    {
        return ['jenis' => JenisPoin::class, 'tingkat' => TingkatPelanggaran::class, 'is_aktif' => 'boolean', 'poin' => 'integer'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    public function labelLengkap(): string
    {
        return "{$this->nama} ({$this->poin} poin)";
    }
}
