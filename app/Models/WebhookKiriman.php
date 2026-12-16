<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu kiriman webhook (outbox, D-123): dibuat saat peristiwa terjadi, dikirim job setelah transaksi selesai,
 * dicoba ulang oleh `webhook:proses` dengan jeda bertingkat.
 *
 * @property int $id
 * @property string $uuid
 * @property int $webhook_langganan_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status menunggu|terkirim|gagal
 * @property int $percobaan
 * @property int|null $kode_respons
 * @property string|null $galat
 * @property Carbon $jadwal_kirim
 * @property Carbon|null $terkirim_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read WebhookLangganan|null $langganan
 */
class WebhookKiriman extends Model
{
    public const MENUNGGU = 'menunggu';

    public const TERKIRIM = 'terkirim';

    public const GAGAL = 'gagal';

    protected $table = 'webhook_kiriman';

    protected $fillable = ['uuid', 'webhook_langganan_id', 'event', 'payload', 'status', 'percobaan', 'kode_respons', 'galat', 'jadwal_kirim', 'terkirim_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'array', 'percobaan' => 'integer', 'kode_respons' => 'integer', 'jadwal_kirim' => 'datetime', 'terkirim_pada' => 'datetime'];
    }

    /** @return BelongsTo<WebhookLangganan, $this> */
    public function langganan(): BelongsTo
    {
        return $this->belongsTo(WebhookLangganan::class, 'webhook_langganan_id')->withTrashed();
    }
}
