<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengajuan top-up saldo koperasi oleh wali (atau petugas) → verifikasi bendahara.
 *
 * @property int $id
 * @property string $nomor
 * @property int $santri_id
 * @property int $unit_id
 * @property int|null $wali_id
 * @property int $jumlah
 * @property string $metode
 * @property Carbon|null $tanggal_transfer
 * @property string|null $bukti_path
 * @property string|null $catatan
 * @property StatusDokumen $status
 * @property int|null $akun_kas_id
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_pada
 * @property string|null $alasan_tolak
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TopupRequest extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'topup_request';

    protected $fillable = ['nomor', 'santri_id', 'unit_id', 'wali_id', 'jumlah', 'metode', 'tanggal_transfer', 'bukti_path', 'catatan', 'status', 'akun_kas_id', 'diverifikasi_oleh', 'diverifikasi_pada', 'alasan_tolak', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'tanggal_transfer' => 'date', 'status' => StatusDokumen::class, 'diverifikasi_pada' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Wali, $this> */
    public function wali(): BelongsTo
    {
        return $this->belongsTo(Wali::class);
    }
}
