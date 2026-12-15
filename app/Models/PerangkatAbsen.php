<?php

namespace App\Models;

use App\Enums\JenisPerangkat;
use App\Enums\ModePerangkat;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tablet kiosk atau pembaca RFID (SPEC §6.4). Token hanya disimpan sebagai sha256 (D-042).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property JenisPerangkat $jenis
 * @property ModePerangkat $mode
 * @property string|null $token_hash
 * @property string|null $kode_aktivasi_hash
 * @property Carbon|null $kode_aktivasi_kedaluwarsa
 * @property bool $aktif
 * @property Carbon|null $terakhir_aktif
 * @property string|null $keterangan
 * @property-read Unit|null $unit
 */
class PerangkatAbsen extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'perangkat_absen';

    protected $fillable = ['unit_id', 'nama', 'jenis', 'mode', 'token_hash', 'kode_aktivasi_hash', 'kode_aktivasi_kedaluwarsa', 'aktif', 'terakhir_aktif', 'keterangan'];

    protected $hidden = ['token_hash', 'kode_aktivasi_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'jenis' => JenisPerangkat::class,
            'mode' => ModePerangkat::class,
            'aktif' => 'boolean',
            'kode_aktivasi_kedaluwarsa' => 'datetime',
            'terakhir_aktif' => 'datetime',
        ];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Perangkat aktif pemilik token (null bila salah/nonaktif). */
    public static function dariToken(string $token): ?self
    {
        if ($token === '') {
            return null;
        }

        return self::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('token_hash', self::hashToken($token))->where('aktif', true)->first();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
