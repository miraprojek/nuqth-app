<?php

namespace App\Models;

use App\Enums\StatusTransaksi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Jurnal umum di atas ambang yang menunggu persetujuan; diposting saat disetujui.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property Carbon $tanggal
 * @property string $keterangan
 * @property list<array{akun_id: int, debit: int, kredit: int, dana: string, keterangan?: string|null}> $baris
 * @property int $total
 * @property StatusTransaksi $status
 * @property int|null $jurnal_id
 * @property int|null $created_by
 */
class JurnalDraf extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'jurnal_draf';

    protected $fillable = ['unit_id', 'tanggal', 'keterangan', 'baris', 'total', 'status', 'jurnal_id'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'baris' => 'array', 'total' => 'integer', 'status' => StatusTransaksi::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }
}
