<?php

namespace App\Models;

use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Persetujuan generik keuangan (SPEC §7.6): transaksi besar, pembatalan (void), tutup buku.
 * Penyetuju ≠ pengaju (SPEC §5.2 pemisahan tugas).
 *
 * @property int $id
 * @property JenisPersetujuan $jenis
 * @property string $subjek_type
 * @property int $subjek_id
 * @property string $ringkasan
 * @property int $nominal
 * @property array<string, mixed>|null $dampak
 * @property string|null $alasan
 * @property int|null $diajukan_oleh
 * @property string $diajukan_via
 * @property int|null $agent_token_id
 * @property StatusPersetujuan $status
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property string|null $catatan_keputusan
 * @property Carbon $created_at
 * @property-read User|null $pengaju
 * @property-read User|null $pemutus
 */
class Persetujuan extends Model
{
    use HasPembuat;

    protected $table = 'persetujuan';

    protected $fillable = ['jenis', 'subjek_type', 'subjek_id', 'ringkasan', 'nominal', 'dampak', 'alasan', 'diajukan_oleh', 'diajukan_via', 'agent_token_id', 'status', 'diputuskan_oleh', 'diputuskan_pada', 'catatan_keputusan'];

    protected function casts(): array
    {
        return ['jenis' => JenisPersetujuan::class, 'status' => StatusPersetujuan::class, 'nominal' => 'integer', 'dampak' => 'array', 'diputuskan_pada' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diajukan_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }
}
