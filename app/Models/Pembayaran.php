<?php

namespace App\Models;

use App\Enums\MetodeBayar;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Pembayaran tagihan santri (kwitansi). Satu pembayaran boleh melunasi beberapa tagihan (alokasi).
 *
 * @property int $id
 * @property string $nomor
 * @property int $unit_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property MetodeBayar $metode
 * @property int $akun_kas_id
 * @property int $jumlah
 * @property int $kode_unik
 * @property int $jumlah_diterima
 * @property int $titipan kelebihan bayar yang menjadi titipan santri (D-082)
 * @property int|null $payment_invoice_id
 * @property string|null $penyetor
 * @property string|null $catatan
 * @property string|null $ref_gateway
 * @property string $status diterima|batal
 * @property int|null $jurnal_id
 * @property int|null $diterima_oleh
 * @property Carbon $created_at
 * @property-read Santri $santri
 * @property-read Akun $akunKas
 * @property-read User|null $penerima
 * @property-read Collection<int, PembayaranAlokasi> $alokasi
 */
class Pembayaran extends Model
{
    use HasPembuat, TerikatUnit;

    public const DITERIMA = 'diterima';

    public const BATAL = 'batal';

    protected $table = 'pembayaran';

    protected $fillable = ['nomor', 'unit_id', 'santri_id', 'tanggal', 'metode', 'akun_kas_id', 'jumlah', 'kode_unik', 'jumlah_diterima', 'titipan', 'penyetor', 'catatan', 'ref_gateway', 'payment_invoice_id', 'status', 'jurnal_id', 'diterima_oleh'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'metode' => MetodeBayar::class, 'jumlah' => 'integer', 'kode_unik' => 'integer', 'jumlah_diterima' => 'integer', 'titipan' => 'integer'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterima_oleh');
    }

    /** @return HasMany<PembayaranAlokasi, $this> */
    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class);
    }
}
