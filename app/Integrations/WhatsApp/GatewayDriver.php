<?php

namespace App\Integrations\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Gateway WhatsApp self-hosted (mis. berbasis Baileys/whatsapp-web.js) dengan kontrak HTTP sederhana:
 *  POST {url}/send   header X-Api-Key, JSON {to, message, media_url?} → 2xx {id?}
 *  GET  {url}/status header X-Api-Key → 2xx {connected: bool, info?}
 */
final class GatewayDriver implements WhatsAppDriver
{
    public function __construct(private readonly string $url, private readonly string $apiKey) {}

    public function kirim(string $tujuan, string $pesan, ?string $media = null): HasilKirim
    {
        try {
            $res = Http::timeout(15)->acceptJson()->withHeaders(['X-Api-Key' => $this->apiKey])
                ->post(rtrim($this->url, '/').'/send', array_filter(['to' => $tujuan, 'message' => $pesan, 'media_url' => $media]));
        } catch (ConnectionException $e) {
            return HasilKirim::gagal('Gateway tidak terjangkau: '.$e->getMessage());
        }

        if ($res->successful()) {
            $id = $res->json('id');

            return HasilKirim::sukses(is_scalar($id) ? (string) $id : null);
        }

        // 4xx selain 429 = permintaan salah (nomor tidak valid, kunci salah) → tidak diulang.
        return HasilKirim::gagal("Gateway menolak (HTTP {$res->status()})", $res->status() === 429 || $res->serverError());
    }

    public function status(): StatusPerangkat
    {
        try {
            $res = Http::timeout(10)->acceptJson()->withHeaders(['X-Api-Key' => $this->apiKey])->get(rtrim($this->url, '/').'/status');
        } catch (ConnectionException) {
            return new StatusPerangkat(false, 'Gateway tidak terjangkau.');
        }

        return $res->successful() && $res->json('connected') === true
            ? new StatusPerangkat(true, 'Terhubung.')
            : new StatusPerangkat(false, "Belum terhubung (HTTP {$res->status()}).");
    }
}
