<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Periode akuntansi bulanan (SPEC §7.6, §9 butir 4). Periode `ditutup` menolak posting baru.
 *
 * @property int $id
 * @property int $tahun
 * @property int $bulan
 * @property string $status terbuka|ditutup
 * @property Carbon|null $ditutup_pada
 * @property int|null $ditutup_oleh
 * @property-read User|null $penutup
 */
class PeriodeAkuntansi extends Model
{
    use HasPembuat;

    public const TERBUKA = 'terbuka';

    public const DITUTUP = 'ditutup';

    protected $table = 'periode_akuntansi';

    protected $fillable = ['tahun', 'bulan', 'status', 'ditutup_pada', 'ditutup_oleh'];

    protected function casts(): array
    {
        return ['tahun' => 'integer', 'bulan' => 'integer', 'ditutup_pada' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function penutup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }

    public function ditutup(): bool
    {
        return $this->status === self::DITUTUP;
    }

    public function awal(): Carbon
    {
        return Carbon::create($this->tahun, $this->bulan, 1)->startOfDay();
    }

    public function akhir(): Carbon
    {
        return $this->awal()->endOfMonth()->startOfDay();
    }

    public function label(): string
    {
        return $this->awal()->translatedFormat('F Y');
    }
}
