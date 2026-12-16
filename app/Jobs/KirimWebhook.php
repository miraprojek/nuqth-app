<?php

namespace App\Jobs;

use App\Models\WebhookKiriman;
use App\Support\Integrasi\UrlAman;
use App\Support\Integrasi\Webhook;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Kirim satu webhook (D-123). Gagal → dijadwalkan ulang (jeda `nuqth_webhook.jeda_menit`) dan diambil lagi
 * oleh `webhook:proses`; job ini tidak men-dispatch dirinya sendiri (aman untuk antrean sync).
 */
class KirimWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $kirimanId) {}

    public function handle(): void
    {
        $kunci = Cache::lock('webhook-kiriman:'.$this->kirimanId, 60);

        if (! $kunci->get()) {
            return;
        }

        try {
            $this->kirim();
        } finally {
            $kunci->release();
        }
    }

    private function kirim(): void
    {
        $k = WebhookKiriman::query()->with('langganan')->find($this->kirimanId);

        if ($k === null || $k->status !== WebhookKiriman::MENUNGGU || $k->jadwal_kirim->isFuture()) {
            return;
        }

        $l = $k->langganan;

        if ($l === null || $l->trashed() || ! $l->is_aktif) {
            $k->forceFill(['status' => WebhookKiriman::GAGAL, 'galat' => 'Langganan nonaktif atau dihapus.'])->save();

            return;
        }

        $badan = (string) json_encode($k->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $tolak = UrlAman::periksa($l->url);
        [$kode, $galat] = [null, $tolak];

        if ($tolak === null) {
            try {
                $r = Http::timeout((int) config('nuqth.api.webhook_batas_waktu_detik', 10))
                    ->withoutRedirecting()
                    ->withHeaders([
                        'User-Agent' => 'NUQTH-Webhook/1.0',
                        'X-Nuqth-Event' => $k->event,
                        'X-Nuqth-Delivery' => $k->uuid,
                        'X-Nuqth-Signature' => Webhook::tandaTangan($l->rahasia, $badan, time()),
                    ])
                    ->withBody($badan, 'application/json')
                    ->post($l->url);
                $kode = $r->status();
                $galat = $r->successful() ? null : 'HTTP '.$kode;
            } catch (Throwable $e) {
                $galat = mb_substr(class_basename($e).': '.$e->getMessage(), 0, 480);
            }
        }

        $percobaan = $k->percobaan + 1;

        if ($galat === null) {
            $k->forceFill(['status' => WebhookKiriman::TERKIRIM, 'percobaan' => $percobaan, 'kode_respons' => $kode, 'galat' => null, 'terkirim_pada' => now()])->save();
            $l->forceFill(['gagal_beruntun' => 0, 'terakhir_kirim_pada' => now()])->saveQuietly();

            return;
        }

        /** @var list<int> $jeda */
        $jeda = array_values(array_map('intval', (array) config('nuqth_webhook.jeda_menit', [1, 5, 30, 120, 360])));
        $habis = $tolak !== null || $percobaan > count($jeda);

        $k->forceFill([
            'status' => $habis ? WebhookKiriman::GAGAL : WebhookKiriman::MENUNGGU, 'percobaan' => $percobaan, 'kode_respons' => $kode, 'galat' => $galat,
            'jadwal_kirim' => $habis ? $k->jadwal_kirim : now()->addMinutes($jeda[$percobaan - 1]),
        ])->save();

        if ($habis) {
            $gagal = $l->gagal_beruntun + 1;
            $l->forceFill(['gagal_beruntun' => $gagal, 'is_aktif' => $gagal < (int) config('nuqth_webhook.nonaktif_setelah_gagal', 20)])->saveQuietly();
        }
    }
}
