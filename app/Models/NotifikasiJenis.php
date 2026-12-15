<?php

namespace App\Models;

use App\Enums\PrioritasNotifikasi;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Konfigurasi satu jenis notifikasi bawaan (SPEC §10.3): kanal, prioritas, templat, bundel.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string|null $deskripsi
 * @property string $penerima
 * @property bool $aktif
 * @property list<string> $kanal
 * @property PrioritasNotifikasi $prioritas
 * @property string $templat
 * @property int|null $bundel_menit
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class NotifikasiJenis extends Model
{
    use HasPembuat;

    protected $table = 'notifikasi_jenis';

    protected $fillable = ['kode', 'nama', 'deskripsi', 'penerima', 'aktif', 'kanal', 'prioritas', 'templat', 'bundel_menit'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aktif' => 'boolean', 'kanal' => 'array', 'prioritas' => PrioritasNotifikasi::class, 'bundel_menit' => 'integer'];
    }
}
