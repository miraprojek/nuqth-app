<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Bukti potong PPh 21 (gaji) / PPh 23 (jasa vendor) — Pusat Pajak.
 *
 * @property int $id
 * @property string $nomor
 * @property string $jenis
 * @property int $tahun
 * @property int $bulan
 * @property string $penerima_type
 * @property int $penerima_id
 * @property string $nama_penerima
 * @property string|null $npwp
 * @property int $bruto
 * @property int $tarif_bp
 * @property int $pph
 * @property string $sumber_type
 * @property int $sumber_id
 * @property StatusDokumen $status
 * @property int|null $pajak_setor_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BuktiPotong extends Model
{
    use HasPembuat;

    protected $table = 'bukti_potong';

    protected $fillable = ['nomor', 'jenis', 'tahun', 'bulan', 'penerima_type', 'penerima_id', 'nama_penerima', 'npwp', 'bruto', 'tarif_bp', 'pph', 'sumber_type', 'sumber_id', 'status', 'pajak_setor_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['bruto' => 'integer', 'pph' => 'integer', 'tarif_bp' => 'integer', 'status' => StatusDokumen::class];
    }
}
