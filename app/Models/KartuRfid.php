<?php

namespace App\Models;

use App\Enums\JenisOrang;
use App\Enums\StatusKartuRfid;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\MilikOrang;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Kartu RFID santri/pegawai (SPEC §6.4, §7.3 `rfid_cards`). Satu kartu aktif per pemilik (dijamin DB).
 *
 * @property int $id
 * @property string $uid
 * @property JenisOrang $pemilik_type
 * @property int $pemilik_id
 * @property int|null $unit_id
 * @property StatusKartuRfid $status
 * @property Carbon|null $diberikan_pada
 * @property string|null $keterangan
 */
class KartuRfid extends Model
{
    use HasPembuat, MilikOrang, SoftDeletes, TerikatUnit;

    protected $table = 'rfid_cards';

    protected $fillable = ['uid', 'pemilik_type', 'pemilik_id', 'unit_id', 'status', 'diberikan_pada', 'keterangan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pemilik_type' => JenisOrang::class, 'status' => StatusKartuRfid::class, 'diberikan_pada' => 'date'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    protected static function awalanOrang(): string
    {
        return 'pemilik';
    }

    /**
     * Samakan UID dari berbagai pembaca: buang spasi/titik dua/strip, huruf besar.
     * Null bila bukan heksadesimal/desimal 4–32 karakter.
     */
    public static function normalisasiUid(mixed $uid): ?string
    {
        if (! is_string($uid) && ! is_int($uid)) {
            return null;
        }

        $uid = strtoupper((string) preg_replace('/[\s:\-]/', '', (string) $uid));

        return preg_match('/^[0-9A-F]{4,32}$/', $uid) === 1 ? $uid : null;
    }
}
