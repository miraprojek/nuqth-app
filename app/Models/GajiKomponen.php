<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Komponen gaji: pendapatan (gaji pokok, tunjangan, uang hadir) atau potongan (PPh 21, BPJS, koperasi) — SPEC §6.10.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string $jenis
 * @property string $hitung
 * @property int|null $akun_id
 * @property bool $kena_pajak
 * @property bool $is_aktif
 * @property int $urutan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class GajiKomponen extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'gaji_komponen';

    protected $fillable = ['kode', 'nama', 'jenis', 'hitung', 'akun_id', 'kena_pajak', 'is_aktif', 'urutan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kena_pajak' => 'boolean', 'is_aktif' => 'boolean'];
    }

    /** @return BelongsTo<Akun, $this> */
    public function akun(): BelongsTo
    {
        return $this->belongsTo(Akun::class)->withTrashed();
    }
}
