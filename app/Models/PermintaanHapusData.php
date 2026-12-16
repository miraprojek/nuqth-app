<?php

namespace App\Models;

use App\Enums\StatusHapusData;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Permintaan hapus data dari halaman publik /hapus-data (SPEC §11, §14). Kontak hanya tampil bermasker.
 *
 * @property int $id
 * @property string $nomor
 * @property string $nama
 * @property string $kontak
 * @property string $hubungan
 * @property string $alasan
 * @property StatusHapusData $status
 * @property string|null $catatan
 * @property int|null $ditangani_oleh
 * @property Carbon|null $ditangani_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PermintaanHapusData extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'permintaan_hapus_data';

    public const HUBUNGAN = ['santri' => 'Santri', 'wali' => 'Wali santri', 'alumni' => 'Alumni', 'pegawai' => 'Pegawai', 'lainnya' => 'Lainnya'];

    protected $fillable = ['nomor', 'nama', 'kontak', 'hubungan', 'alasan', 'status', 'catatan', 'ditangani_oleh', 'ditangani_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusHapusData::class, 'ditangani_pada' => 'datetime'];
    }

    /** Kontak bermasker: 0812****7890 / a***@contoh.id. */
    public function kontakMasker(): string
    {
        $k = $this->kontak;

        if (str_contains($k, '@')) {
            [$nama, $domain] = explode('@', $k, 2);

            return mb_substr($nama, 0, 1).'***@'.$domain;
        }

        $digit = preg_replace('/\D/', '', $k) ?? '';

        return strlen($digit) <= 6 ? '***' : substr($digit, 0, 4).str_repeat('*', max(strlen($digit) - 8, 2)).substr($digit, -4);
    }

    /** @return BelongsTo<User, $this> */
    public function penangan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh');
    }
}
