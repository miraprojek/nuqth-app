<?php

namespace App\Integrations\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Fonnte (api.fonnte.com): POST /send dengan header Authorization: <token perangkat>, form target/message/url.
 * Respons {status: true|false, id?, reason?}. Status perangkat: POST /device.
 */
final class FonnteDriver implements WhatsAppDriver
{
    public const URL = 'https://api.fonnte.com';

    public function __construct(private readonly string $token, private readonly string $url = self::URL) {}

    public function kirim(string $tujuan, string $pesan, ?string $media = null): HasilKirim
    {
        try {
            $res = Http::timeout(20)->asForm()->withHeaders(['Authorization' => $this->token])
                ->post(rtrim($this->url, '/').'/send', array_filter(['target' => $tujuan, 'message' => $pesan, 'url' => $media, 'countryCode' => '62']));
        } catch (ConnectionException $e) {
            return HasilKirim::gagal('Fonnte tidak terjangkau: '.$e->getMessage());
        }

        if ($res->successful() && $res->json('status') === true) {
            $id = $res->json('id');

            return HasilKirim::sukses(is_array($id) ? (string) ($id[0] ?? '') : (is_scalar($id) ? (string) $id : null));
        }

        $alasan = $res->json('reason');

        return HasilKirim::gagal('Fonnte: '.(is_string($alasan) ? $alasan : "HTTP {$res->status()}"), $res->status() >= 500 || $res->status() === 429);
    }

    public function status(): StatusPerangkat
    {
        try {
            $res = Http::timeout(10)->withHeaders(['Authorization' => $this->token])->post(rtrim($this->url, '/').'/device');
        } catch (ConnectionException) {
            return new StatusPerangkat(false, 'Fonnte tidak terjangkau.');
        }

        $status = $res->json('device_status');

        return $res->successful() && $status === 'connect'
            ? new StatusPerangkat(true, 'Terhubung.')
            : new StatusPerangkat(false, 'Perangkat Fonnte '.(is_string($status) ? $status : 'tidak diketahui').'.');
    }
}
