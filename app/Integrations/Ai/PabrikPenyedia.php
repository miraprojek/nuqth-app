<?php

namespace App\Integrations\Ai;

/**
 * Membangun rantai penyedia: 1 utama + maks. 3 cadangan (SPEC §6.5, §10.4, D-128).
 * Urutan dari pengaturan `ai.urutan_penyedia`, bila kosong dari `config('nuqth_ai.urutan_bawaan')` (AI_URUTAN / AI_DRIVER lama).
 * Penyedia tanpa kunci API dilewati; `fake` tidak butuh kunci.
 */
final class PabrikPenyedia
{
    public const MAKS = 4;

    /** @return list<string> */
    public static function urutan(): array
    {
        $atur = pengaturan('ai.urutan_penyedia', '');
        $daftar = is_array($atur) ? $atur : explode(',', (string) $atur);
        $daftar = array_values(array_filter(array_map(fn (mixed $d): string => trim((string) $d), $daftar)));

        if ($daftar === []) {
            /** @var list<string> $daftar */
            $daftar = config('nuqth_ai.urutan_bawaan', []);
        }

        return array_slice(array_values(array_unique(array_filter($daftar, fn (string $d): bool => array_key_exists($d, self::dikenal())))), 0, self::MAKS);
    }

    /** @return list<PenyediaAi> */
    public static function rantai(): array
    {
        return array_values(array_filter(array_map(self::buat(...), self::urutan())));
    }

    /** @return array<string, array{label: string, model: string, base_url?: string}> */
    public static function dikenal(): array
    {
        /** @var array<string, array{label: string, model: string, base_url?: string}> */
        return config('nuqth_ai.penyedia', []);
    }

    public static function terpasang(string $kode): bool
    {
        return $kode === 'fake' || self::kunci($kode) !== '';
    }

    public static function buat(string $kode): ?PenyediaAi
    {
        $info = self::dikenal()[$kode] ?? null;

        if ($info === null || ! self::terpasang($kode)) {
            return null;
        }

        $kunci = self::kunci($kode);
        $lama = config('services.ai.driver') === $kode;
        $model = (string) (config("services.ai.penyedia.{$kode}.model") ?: ($lama ? config('services.ai.model') : '') ?: $info['model']);
        $url = (string) (config("services.ai.penyedia.{$kode}.base_url") ?: ($lama ? config('services.ai.base_url') : '') ?: ($info['base_url'] ?? ''));

        return match ($kode) {
            'fake' => new PenyediaPalsu($model),
            'openai', 'groq' => new OpenAiKompatibel($kunci, $model, $url, $kode),
            'kustom' => $url === '' ? null : new OpenAiKompatibel($kunci, $model, $url, 'kustom'),
            'anthropic' => new Anthropic($kunci, $model, $url),
            'gemini' => new Gemini($kunci, $model, $url),
            default => null,
        };
    }

    private static function kunci(string $kode): string
    {
        $kunci = (string) config("services.ai.penyedia.{$kode}.api_key");

        // Kompatibel Fase 8: AI_DRIVER + AI_API_KEY tunggal.
        if ($kunci === '' && config('services.ai.driver') === $kode) {
            $kunci = (string) config('services.ai.api_key');
        }

        return $kunci;
    }
}
