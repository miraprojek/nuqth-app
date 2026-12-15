<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Registri peran & izin (config/nuqth_izin.php, SPEC §5).
 *
 * Slug peran stabil; label tidak di-hardcode di UI: pengaturan `peran.<slug>`
 * menimpa label bawaan, dan peran bertanda `istilah` mengikuti istilah pondok.
 */
final class Peran
{
    public const SUPER_ADMIN = 'super_admin';

    /**
     * @return array<string, array{label: string, istilah?: string, panel: bool, istimewa: bool, izin: list<string>}>
     */
    public static function bawaan(): array
    {
        /** @var array<string, array{label: string, istilah?: string, panel: bool, istimewa: bool, izin: list<string>}> */
        return (array) config('nuqth_izin.peran', []);
    }

    public static function isBawaan(string $slug): bool
    {
        return array_key_exists($slug, self::bawaan());
    }

    public static function label(string $slug): string
    {
        $override = pengaturan("peran.{$slug}");

        if (is_string($override) && $override !== '') {
            return $override;
        }

        $config = self::bawaan()[$slug] ?? null;

        if ($config === null) {
            return Str::headline($slug);
        }

        return isset($config['istilah']) ? istilah($config['istilah']) : $config['label'];
    }

    /**
     * Peran istimewa hanya boleh diberikan/dicabut oleh pemegang `peran.assign`.
     * Peran buatan pondok dianggap istimewa (aman secara bawaan).
     */
    public static function istimewa(string $slug): bool
    {
        return self::bawaan()[$slug]['istimewa'] ?? true;
    }

    /** Peran yang boleh masuk panel admin. Peran buatan pondok = staf. */
    public static function bolehPanel(string $slug): bool
    {
        return self::bawaan()[$slug]['panel'] ?? true;
    }

    /** @return list<string> */
    public static function wajib2fa(): array
    {
        /** @var list<string> */
        return (array) config('nuqth_izin.wajib_2fa', []);
    }

    /**
     * Semua izin terdaftar, mis. ['unit.view', 'unit.create', ...].
     *
     * @return list<string>
     */
    public static function semuaIzin(): array
    {
        $izin = [];

        foreach (self::modul() as $modul => $definisi) {
            foreach (array_keys($definisi['aksi']) as $aksi) {
                $izin[] = "{$modul}.{$aksi}";
            }
        }

        return $izin;
    }

    /**
     * @return array<string, array{label: string, aksi: array<string, string>}>
     */
    public static function modul(): array
    {
        /** @var array<string, array{label: string, aksi: array<string, string>}> */
        return (array) config('nuqth_izin.modul', []);
    }

    /** Label izin, mis. "Unit Pendidikan — Tambah". */
    public static function labelIzin(string $izin): string
    {
        [$modul, $aksi] = array_pad(explode('.', $izin, 2), 2, '');
        $definisi = self::modul()[$modul] ?? null;

        if ($definisi === null) {
            return $izin;
        }

        return $definisi['label'].' — '.($definisi['aksi'][$aksi] ?? $aksi);
    }

    /**
     * Izin bawaan sebuah peran (pola sudah diuraikan).
     *
     * @return list<string>
     */
    public static function izinBawaan(string $slug): array
    {
        return self::uraikan(self::bawaan()[$slug]['izin'] ?? []);
    }

    /**
     * Uraikan pola '*', 'modul.*', '*.aksi' menjadi daftar izin terdaftar.
     *
     * @param  list<string>  $pola
     * @return list<string>
     */
    public static function uraikan(array $pola): array
    {
        $semua = self::semuaIzin();
        $hasil = [];

        foreach ($pola as $p) {
            foreach ($semua as $izin) {
                if (Str::is($p, $izin)) {
                    $hasil[] = $izin;
                }
            }
        }

        return array_values(array_unique($hasil));
    }
}
