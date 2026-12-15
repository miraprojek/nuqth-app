<?php

namespace App\Support\Notifikasi;

use App\Integrations\WhatsApp\HasilKirim;
use App\Models\PushSubscription;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Web Push VAPID (RFC 8292) tanpa pustaka tambahan (D-095): pesan dikirim TANPA payload ("tickle"); service worker
 * lalu mengambil notifikasi terbaru pengguna dari server. Isi tidak pernah melewati layanan push pihak ketiga, dan
 * tidak perlu enkripsi payload RFC 8291. Kunci: VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY (base64url, P-256) di .env.
 */
class WebPush
{
    public static function siap(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    /** Kirim tickle ke semua langganan pengguna; langganan kedaluwarsa (404/410) dihapus. */
    public function kirimKe(int $userId): HasilKirim
    {
        if (! self::siap()) {
            return HasilKirim::gagal('Kunci VAPID belum diatur.', false);
        }

        $langganan = PushSubscription::query()->where('user_id', $userId)->get();

        if ($langganan->isEmpty()) {
            return HasilKirim::gagal('Pengguna belum mengaktifkan notifikasi peramban.', false);
        }

        $berhasil = 0;
        $galat = null;

        foreach ($langganan as $l) {
            try {
                $res = Http::timeout(10)->withHeaders([
                    'TTL' => '86400', 'Urgency' => 'normal', 'Content-Length' => '0',
                    'Authorization' => $this->otorisasi($l->endpoint),
                ])->withBody('', 'application/octet-stream')->post($l->endpoint);
            } catch (ConnectionException $e) {
                $galat = $e->getMessage();

                continue;
            }

            if ($res->successful()) {
                $berhasil++;
            } elseif (in_array($res->status(), [404, 410], true)) {
                $l->delete();
            } else {
                $galat = "Layanan push menolak (HTTP {$res->status()}).";
            }
        }

        return $berhasil > 0 ? HasilKirim::sukses() : HasilKirim::gagal($galat ?? 'Semua langganan push kedaluwarsa.', $galat !== null);
    }

    /** Header `Authorization: vapid t=<JWT ES256>, k=<kunci publik>`. */
    public function otorisasi(string $endpoint): string
    {
        $bagian = parse_url($endpoint);
        $aud = ($bagian['scheme'] ?? 'https').'://'.($bagian['host'] ?? '');
        $kepala = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR));
        $klaim = self::b64(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600,
            'sub' => 'mailto:'.((string) pengaturan('pondok.email', '') ?: 'admin@'.parse_url((string) config('app.url'), PHP_URL_HOST))], JSON_THROW_ON_ERROR));
        $masukan = "{$kepala}.{$klaim}";

        $kunci = openssl_pkey_get_private(self::pem((string) config('services.webpush.private_key'), (string) config('services.webpush.public_key')));

        if ($kunci === false || ! openssl_sign($masukan, $tandaDer, $kunci, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Kunci privat VAPID tidak valid.');
        }

        return 'vapid t='.$masukan.'.'.self::b64(self::derKeRaw($tandaDer)).', k='.config('services.webpush.public_key');
    }

    /** @return array{public: string, private: string} pasangan kunci baru (base64url) */
    public static function buatKunci(): array
    {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);

        if ($k === false) {
            throw new RuntimeException('OpenSSL tidak mendukung kurva P-256.');
        }

        /** @var array{ec: array{x: string, y: string, d: string}} $d */
        $d = openssl_pkey_get_details($k);

        return [
            'public' => self::b64("\x04".str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT)),
            'private' => self::b64(str_pad($d['ec']['d'], 32, "\0", STR_PAD_LEFT)),
        ];
    }

    private static function pem(string $privat, string $publik): string
    {
        $der = hex2bin('30770201010420').self::unb64($privat).hex2bin('a00a06082a8648ce3d030107a144034200').self::unb64($publik);

        return "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";
    }

    /** Tanda tangan ECDSA DER → r||s 64 bita (format JWS). */
    private static function derKeRaw(string $der): string
    {
        $pos = 3;
        $panjangR = ord($der[$pos]);
        $r = substr($der, $pos + 1, $panjangR);
        $pos += 1 + $panjangR + 1;
        $panjangS = ord($der[$pos]);
        $s = substr($der, $pos + 1, $panjangS);

        $rapikan = fn (string $x): string => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);

        return $rapikan($r).$rapikan($s);
    }

    private static function b64(string $biner): string
    {
        return rtrim(strtr(base64_encode($biner), '+/', '-_'), '=');
    }

    private static function unb64(string $teks): string
    {
        return (string) base64_decode(strtr($teks, '-_', '+/'), true);
    }
}
