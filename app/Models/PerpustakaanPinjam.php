<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sirkulasi: pinjam/kembali + denda otomatis (rupiah).
 *
 * @property int $id
 * @property int $perpustakaan_eksemplar_id
 * @property int|null $santri_id
 * @property int|null $user_id
 * @property Carbon $tanggal_pinjam
 * @property Carbon $jatuh_tempo
 * @property Carbon|null $tanggal_kembali
 * @property int $hari_terlambat
 * @property int $denda
 * @property string $status_denda
 * @property int|null $jurnal_id
 * @property string|null $catatan
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PerpustakaanPinjam extends Model
{
    use HasPembuat;

    protected $table = 'perpustakaan_pinjam';

    protected $fillable = ['perpustakaan_eksemplar_id', 'santri_id', 'user_id', 'tanggal_pinjam', 'jatuh_tempo', 'tanggal_kembali', 'hari_terlambat', 'denda', 'status_denda', 'jurnal_id', 'catatan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal_pinjam' => 'date', 'jatuh_tempo' => 'date', 'tanggal_kembali' => 'date', 'hari_terlambat' => 'integer', 'denda' => 'integer'];
    }

    /** @return BelongsTo<PerpustakaanEksemplar, $this> */
    public function eksemplar(): BelongsTo
    {
        return $this->belongsTo(PerpustakaanEksemplar::class, 'perpustakaan_eksemplar_id');
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
