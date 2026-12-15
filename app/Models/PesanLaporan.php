<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Laporan pesan bermasalah untuk moderasi.
 *
 * @property int $id
 * @property int $pesan_id
 * @property int $pelapor_id
 * @property string $alasan
 * @property StatusLayanan $status
 * @property int|null $ditinjau_oleh
 * @property Carbon|null $ditinjau_pada
 * @property string|null $catatan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PesanLaporan extends Model
{
    protected $table = 'pesan_laporan';

    protected $fillable = ['pesan_id', 'pelapor_id', 'alasan', 'status', 'ditinjau_oleh', 'ditinjau_pada', 'catatan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusLayanan::class, 'ditinjau_pada' => 'datetime'];
    }

    /** @return BelongsTo<Pesan, $this> */
    public function pesan(): BelongsTo
    {
        return $this->belongsTo(Pesan::class, 'pesan_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelapor_id');
    }
}
