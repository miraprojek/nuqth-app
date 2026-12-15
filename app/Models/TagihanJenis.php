<?php

namespace App\Models;

use App\Enums\Dana;
use App\Enums\KategoriTagihan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Jenis tagihan (SPP/syahriah, makan, asrama, …) beserta akun pendapatan & dananya (SPEC §6.11).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode
 * @property string $nama
 * @property KategoriTagihan $kategori
 * @property int $akun_pendapatan_id
 * @property Dana $dana
 * @property int $nominal_bawaan
 * @property string $periodik bulanan|sekali
 * @property int $jatuh_tempo_hari
 * @property bool $is_aktif
 * @property-read Akun $akunPendapatan
 * @property-read Unit|null $unit
 */
class TagihanJenis extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tagihan_jenis';

    protected $fillable = ['unit_id', 'kode', 'nama', 'kategori', 'akun_pendapatan_id', 'dana', 'nominal_bawaan', 'periodik', 'jatuh_tempo_hari', 'is_aktif'];

    protected function casts(): array
    {
        return ['kategori' => KategoriTagihan::class, 'dana' => Dana::class, 'nominal_bawaan' => 'integer', 'jatuh_tempo_hari' => 'integer', 'is_aktif' => 'boolean'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunPendapatan(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_pendapatan_id')->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }
}
