<?php

namespace App\Models;

use App\Enums\JenisUjian;
use App\Enums\ModaUjian;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;

/**
 * Jenis event ujian yang bisa diatur pondok (Tahap 12C-1): PTS, PAS, Syafahi, Tahriri, dst.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property ModaUjian $moda
 * @property JenisUjian $setara
 * @property bool $perlu_kartu
 * @property bool $perlu_ruang
 * @property bool $perlu_naskah
 * @property bool $perlu_berita_acara
 * @property int $urutan
 * @property bool $is_aktif
 */
class UjianJenis extends Model
{
    use HasPembuat;

    protected $table = 'ujian_jenis';

    public const KOLOM = ['kode', 'nama', 'moda', 'setara', 'perlu_kartu', 'perlu_ruang', 'perlu_naskah', 'perlu_berita_acara', 'urutan', 'is_aktif'];

    protected $fillable = self::KOLOM;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'moda' => ModaUjian::class,
            'setara' => JenisUjian::class,
            'perlu_kartu' => 'boolean',
            'perlu_ruang' => 'boolean',
            'perlu_naskah' => 'boolean',
            'perlu_berita_acara' => 'boolean',
            'urutan' => 'integer',
            'is_aktif' => 'boolean',
        ];
    }
}
