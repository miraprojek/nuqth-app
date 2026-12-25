<?php

namespace App\Support\Cadangan;

use Illuminate\Support\Str;

/**
 * Enkripsi berkas besar secara bertahap (XChaCha20-Poly1305 secretstream). Potongan yang diubah, ditukar, atau
 * dibuang membuat pembukaan gagal, karena tiap potongan ber-tag dan potongan terakhir bertanda akhir.
 */
final class SandiBerkas
{
    private const TANDA = 'NUQTHCAD1';

    private const POTONGAN = 1 << 20;

    public static function tutup(string $asal, string $tujuan): void
    {
        $kunci = self::daftarKunci()[0];
        [$status, $kepala] = sodium_crypto_secretstream_xchacha20poly1305_init_push($kunci);
        $baca = self::buka($asal, 'rb');
        $tulis = self::buka($tujuan, 'xb');

        try {
            self::tulis($tulis, self::TANDA.$kepala);
            $isi = self::baca($baca, self::POTONGAN);

            do {
                $berikut = self::baca($baca, self::POTONGAN);
                $tag = $berikut === '' ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                self::tulis($tulis, sodium_crypto_secretstream_xchacha20poly1305_push($status, $isi, self::TANDA, $tag));
                $isi = $berikut;
            } while ($isi !== '');
        } finally {
            fclose($baca);
            fclose($tulis);
        }
    }

    public static function bukaSegel(string $asal, string $tujuan): void
    {
        $baca = self::buka($asal, 'rb');

        try {
            if (self::baca($baca, strlen(self::TANDA)) !== self::TANDA) {
                throw new CadanganGagal('Berkas ini bukan arsip backup NUQTH.');
            }

            $kepala = self::baca($baca, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            $ukuran = self::POTONGAN + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
            $sandi = self::baca($baca, $ukuran);

            if (strlen($kepala) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES || $sandi === '') {
                throw new CadanganGagal('Arsip terpotong.');
            }

            [$status, $hasil] = self::cariKunci($kepala, $sandi);
            $tulis = self::buka($tujuan, 'xb');

            try {
                while (true) {
                    self::tulis($tulis, $hasil[0]);
                    $sandi = self::baca($baca, $ukuran);

                    if ($hasil[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                        break;
                    }

                    $hasil = $sandi === '' ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($status, $sandi, self::TANDA);

                    if ($hasil === false) {
                        throw new CadanganGagal('Arsip rusak, terpotong, atau sudah diubah.');
                    }
                }
            } finally {
                fclose($tulis);
            }

            if ($sandi !== '') {
                throw new CadanganGagal('Ada data tambahan di akhir arsip.');
            }
        } finally {
            fclose($baca);
        }
    }

    /** @return array{string, array{string, int}} status aliran dan potongan pertama yang sudah terbuka */
    private static function cariKunci(string $kepala, string $sandi): array
    {
        foreach (self::daftarKunci() as $kunci) {
            $status = sodium_crypto_secretstream_xchacha20poly1305_init_pull($kepala, $kunci);
            $hasil = sodium_crypto_secretstream_xchacha20poly1305_pull($status, $sandi, self::TANDA);

            if ($hasil !== false) {
                return [$status, $hasil];
            }
        }

        throw new CadanganGagal('Arsip tidak bisa dibuka: APP_KEY berbeda dari saat backup dibuat, atau arsip rusak.');
    }

    /** @return non-empty-list<string> kunci sekarang, lalu APP_PREVIOUS_KEYS */
    private static function daftarKunci(): array
    {
        if (blank(config('app.key'))) {
            throw new CadanganGagal('APP_KEY kosong.');
        }

        return array_map(self::turunkan(...), array_values([(string) config('app.key'), ...array_filter((array) config('app.previous_keys'))]));
    }

    private static function turunkan(string $kunci): string
    {
        $mentah = Str::startsWith($kunci, 'base64:') ? (string) base64_decode(substr($kunci, 7)) : $kunci;

        return hash_hkdf('sha256', $mentah, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, 'nuqth-cadangan-v1');
    }

    /** @return resource */
    private static function buka(string $jalur, string $mode)
    {
        $f = @fopen($jalur, $mode);

        return $f === false ? throw new CadanganGagal("Berkas tidak bisa dibuka: {$jalur}") : $f;
    }

    /** @param  resource  $f */
    private static function baca($f, int $panjang): string
    {
        $isi = stream_get_contents($f, $panjang);

        return $isi === false ? throw new CadanganGagal('Gagal membaca berkas.') : $isi;
    }

    /** @param  resource  $f */
    private static function tulis($f, string $isi): void
    {
        if (fwrite($f, $isi) !== strlen($isi)) {
            throw new CadanganGagal('Gagal menulis berkas. Periksa ruang kosong di disk.');
        }
    }
}
