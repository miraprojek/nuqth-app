<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Langganan webhook keluar (D-123). `rahasia` terenkripsi dan hanya ditampilkan sekali saat dibuat/diputar.
 *
 * @property int $id
 * @property string $nama
 * @property string $url
 * @property string $rahasia
 * @property list<string> $event
 * @property bool $is_aktif
 * @property int $gagal_beruntun
 * @property Carbon|null $terakhir_kirim_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebhookLangganan extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'webhook_langganan';

    protected $fillable = ['nama', 'url', 'rahasia', 'event', 'is_aktif', 'gagal_beruntun', 'terakhir_kirim_pada'];

    protected $hidden = ['rahasia'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rahasia' => 'encrypted', 'event' => 'array', 'is_aktif' => 'boolean', 'gagal_beruntun' => 'integer', 'terakhir_kirim_pada' => 'datetime'];
    }

    /** @return HasMany<WebhookKiriman, $this> */
    public function kiriman(): HasMany
    {
        return $this->hasMany(WebhookKiriman::class);
    }

    /** Rahasia tersamar untuk tampilan: `whsec_••••abcd`. */
    public function rahasiaTersamar(): string
    {
        return 'whsec_••••'.substr($this->rahasia, -4);
    }
}
