<?php

namespace App\Support\Integrasi;

use App\Jobs\KirimWebhook;
use App\Models\WebhookKiriman;
use App\Models\WebhookLangganan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pemancar webhook keluar (pola outbox, D-123): menulis baris `webhook_kiriman` (ikut transaksi pemanggil)
 * lalu men-dispatch job pengirim SETELAH commit — rollback/dry run membatalkan keduanya.
 */
final class Webhook
{
    /** @return list<string> */
    public static function event(): array
    {
        return array_keys((array) config('nuqth_webhook.event', []));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return int jumlah kiriman yang diantrekan
     */
    public static function pancarkan(string $event, array $data, ?int $hanyaLanggananId = null): int
    {
        $langganan = WebhookLangganan::query()->where('is_aktif', true)
            ->when($hanyaLanggananId !== null, fn ($q) => $q->whereKey($hanyaLanggananId), fn ($q) => $q->whereJsonContains('event', $event))
            ->get(['id']);

        if ($langganan->isEmpty()) {
            return 0;
        }

        $ids = [];
        foreach ($langganan as $l) {
            $uuid = (string) Str::uuid();
            $ids[] = WebhookKiriman::query()->create([
                'uuid' => $uuid, 'webhook_langganan_id' => $l->id, 'event' => $event, 'status' => WebhookKiriman::MENUNGGU, 'jadwal_kirim' => now(),
                'payload' => ['id' => $uuid, 'event' => $event, 'terjadi_pada' => now()->toAtomString(), 'data' => $data],
            ])->id;
        }

        DB::afterCommit(function () use ($ids): void {
            foreach ($ids as $id) {
                KirimWebhook::dispatch($id);
            }
        });

        return count($ids);
    }

    /** Header tanda tangan: `t=<unix>,v1=<hex HMAC-SHA256(rahasia, "<t>.<badan>")>`. */
    public static function tandaTangan(string $rahasia, string $badan, int $waktu): string
    {
        return 't='.$waktu.',v1='.hash_hmac('sha256', $waktu.'.'.$badan, $rahasia);
    }

    /** Verifikasi di sisi penerima (dipakai tes & contoh dokumentasi); toleransi waktu bawaan 5 menit. */
    public static function verifikasi(string $rahasia, string $badan, string $header, int $toleransiDetik = 300): bool
    {
        if (preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m) !== 1 || abs(time() - (int) $m[1]) > $toleransiDetik) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $m[1].'.'.$badan, $rahasia), $m[2]);
    }
}
