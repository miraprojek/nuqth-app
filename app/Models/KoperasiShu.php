<?php

namespace App\Models;

use App\Enums\StatusKoperasi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Sisa Hasil Usaha koperasi satu unit untuk satu tahun buku yang sudah ditutup (D-213). Koperasi pondok tidak punya anggota atau
 * simpanan, jadi SHU hanya ditetapkan ke empat pos aset neto.
 *
 * @property int $id
 * @property string $nomor
 * @property int $unit_id
 * @property int $tahun
 * @property string|null $kunci
 * @property StatusKoperasi $status
 * @property array{pendapatan: int, hpp: int, selisih_persediaan: int, selisih_kas: int, beban_operasional: int, hasil: int} $komponen
 * @property int $total
 * @property array<string, array{bp: int, nominal: int}> $alokasi
 * @property int $sisa_pembulatan
 * @property string|null $catatan
 * @property int|null $disusun_oleh
 * @property int|null $disahkan_oleh
 * @property Carbon|null $disahkan_at
 * @property int|null $jurnal_id
 * @property array<string, mixed>|null $data
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property-read Unit $unit
 * @property-read User|null $penyusun
 * @property-read User|null $pengesah
 */
class KoperasiShu extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'koperasi_shu';

    protected $fillable = ['nomor', 'unit_id', 'tahun', 'kunci', 'status', 'komponen', 'total', 'alokasi', 'sisa_pembulatan', 'catatan', 'disusun_oleh', 'disahkan_oleh', 'disahkan_at', 'jurnal_id', 'data'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tahun' => 'integer', 'status' => StatusKoperasi::class, 'komponen' => 'array', 'total' => 'integer', 'alokasi' => 'array', 'sisa_pembulatan' => 'integer', 'disahkan_at' => 'datetime', 'data' => 'array'];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function penyusun(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disusun_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function pengesah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disahkan_oleh');
    }
}
