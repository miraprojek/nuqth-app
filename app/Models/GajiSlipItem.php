<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris rincian slip gaji (pendapatan/potongan).
 *
 * @property int $id
 * @property int $gaji_slip_id
 * @property int|null $gaji_komponen_id
 * @property string $kode
 * @property string $nama
 * @property string $jenis
 * @property int $qty
 * @property int $tarif
 * @property int $jumlah
 * @property int $akun_id
 * @property int|null $pinjaman_pegawai_id
 * @property int $urutan
 */
class GajiSlipItem extends Model
{
    protected $table = 'gaji_slip_item';

    public $timestamps = false;

    protected $fillable = ['gaji_slip_id', 'gaji_komponen_id', 'kode', 'nama', 'jenis', 'qty', 'tarif', 'jumlah', 'akun_id', 'pinjaman_pegawai_id', 'urutan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'tarif' => 'integer', 'qty' => 'integer'];
    }

    /** @return BelongsTo<GajiSlip, $this> */
    public function slip(): BelongsTo
    {
        return $this->belongsTo(GajiSlip::class, 'gaji_slip_id');
    }
}
