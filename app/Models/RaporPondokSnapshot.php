<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Riwayat skor Rapor Pondok harian untuk tren Evaluasi Mudir (SPEC §8.2, §6.9).
 *
 * @property int $id
 * @property Carbon $tanggal
 * @property string $cakupan
 * @property int|null $skor
 * @property int $bidang_cukup
 * @property array<string, array{skor: int|null, cukup: bool}> $rincian
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RaporPondokSnapshot extends Model
{
    use HasPembuat;

    protected $table = 'rapor_pondok_snapshot';

    protected $fillable = ['tanggal', 'cakupan', 'skor', 'bidang_cukup', 'rincian'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'rincian' => 'array', 'skor' => 'integer', 'bidang_cukup' => 'integer'];
    }
}
