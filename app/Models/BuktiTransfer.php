<?php

namespace App\Models;

use App\Enums\StatusBuktiTransfer;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bukti transfer manual (nominal + kode unik 2 digit) yang menunggu verifikasi bendahara (SPEC §9 butir 6).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $santri_id
 * @property string $tujuan tagihan|tabungan
 * @property Carbon $tanggal_transfer
 * @property int $jumlah_transfer
 * @property string|null $bank_pengirim
 * @property string|null $nama_pengirim
 * @property string|null $berkas_path
 * @property string|null $catatan
 * @property string $sumber petugas|wali
 * @property StatusBuktiTransfer $status
 * @property int|null $pembayaran_id
 * @property int|null $tabungan_mutasi_id
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_pada
 * @property string|null $alasan_tolak
 * @property Carbon $created_at
 * @property-read Santri $santri
 * @property-read Pembayaran|null $pembayaran
 */
class BuktiTransfer extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'bukti_transfer';

    protected $fillable = ['unit_id', 'santri_id', 'tujuan', 'tabungan_mutasi_id', 'tanggal_transfer', 'jumlah_transfer', 'bank_pengirim', 'nama_pengirim', 'berkas_path', 'catatan', 'sumber', 'status', 'pembayaran_id', 'diverifikasi_oleh', 'diverifikasi_pada', 'alasan_tolak'];

    protected function casts(): array
    {
        return ['tanggal_transfer' => 'date', 'jumlah_transfer' => 'integer', 'status' => StatusBuktiTransfer::class, 'diverifikasi_pada' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Pembayaran, $this> */
    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class)->withoutGlobalScopes();
    }
}
