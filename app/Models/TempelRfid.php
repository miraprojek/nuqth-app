<?php

namespace App\Models;

use App\Enums\HasilPerangkat;
use App\Enums\JenisOrang;
use App\Models\Concerns\MilikOrang;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat tempel kartu (SPEC §7.3 `rfid_taps`). Log: tidak diubah, tidak dihapus.
 *
 * @property int $id
 * @property int $perangkat_id
 * @property int|null $rfid_card_id
 * @property string $uid
 * @property JenisOrang|null $pemilik_type
 * @property int|null $pemilik_id
 * @property int|null $unit_id
 * @property Carbon $waktu
 * @property HasilPerangkat $hasil
 * @property string|null $alasan
 * @property string|null $ref_type
 * @property int|null $ref_id
 * @property-read PerangkatAbsen $perangkat
 */
class TempelRfid extends Model
{
    use MilikOrang, TerikatUnit;

    protected $table = 'rfid_taps';

    protected $fillable = ['perangkat_id', 'rfid_card_id', 'uid', 'pemilik_type', 'pemilik_id', 'unit_id', 'waktu', 'hasil', 'alasan', 'ref_type', 'ref_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pemilik_type' => JenisOrang::class, 'waktu' => 'datetime', 'hasil' => HasilPerangkat::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    protected static function awalanOrang(): string
    {
        return 'pemilik';
    }

    /** @return BelongsTo<PerangkatAbsen, $this> */
    public function perangkat(): BelongsTo
    {
        return $this->belongsTo(PerangkatAbsen::class)->withoutGlobalScopes();
    }
}
