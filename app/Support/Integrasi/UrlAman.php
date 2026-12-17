<?php

namespace App\Support\Integrasi;

/**
 * Penjaga SSRF untuk URL webhook (D-123): hanya https, port standar, dan host yang SEMUA alamatnya publik
 * (bukan loopback/privat/link-local/cadangan). Diperiksa saat disimpan DAN tepat sebelum setiap kiriman
 * (mencegah DNS rebinding). `nuqth.api.webhook_izinkan_lokal` melonggarkan untuk pengembangan/tes saja.
 */
final class UrlAman
{
    /** Pesan kesalahan, atau null bila aman. */
    public static function periksa(string $url): ?string
    {
        $bagian = parse_url($url);

        if ($bagian === false || ! isset($bagian['scheme'], $bagian['host'])) {
            return 'URL tidak valid.';
        }

        if (isset($bagian['user']) || isset($bagian['pass'])) {
            return 'URL tidak boleh memuat nama pengguna/sandi.';
        }

        $lokal = (bool) config('nuqth.api.webhook_izinkan_lokal', false);
        $skema = strtolower($bagian['scheme']);

        if ($skema !== 'https' && ! ($lokal && $skema === 'http')) {
            return 'Webhook wajib memakai https.';
        }

        if ($lokal) {
            return null;
        }

        if (isset($bagian['port']) && ! in_array((int) $bagian['port'], [443, 8443], true)) {
            return 'Port tidak diizinkan (gunakan 443/8443).';
        }

        $host = trim($bagian['host'], '[]');
        $alamat = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolusi($host);

        if ($alamat === []) {
            return 'Host tidak dapat di-resolve.';
        }

        foreach ($alamat as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return 'Host mengarah ke alamat jaringan internal/cadangan.';
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function resolusi(string $host): array
    {
        $hasil = [];
        foreach ([DNS_A, DNS_AAAA] as $jenis) {
            $rekaman = @dns_get_record($host, $jenis);
            foreach (is_array($rekaman) ? $rekaman : [] as $r) {
                $ip = $r['ip'] ?? $r['ipv6'] ?? null;
                if (is_string($ip)) {
                    $hasil[] = $ip;
                }
            }
        }

        return array_values(array_unique($hasil));
    }
}
