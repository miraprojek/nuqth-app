<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan key/value (tabel `settings`) dengan default dari config('nuqth.settings').
 *
 * Penulisan dari UI/API/MCP harus lewat Action Sistem\UbahPengaturan agar tercatat di audit.
 */
final class Settings
{
    private const CACHE_KEY = 'nuqth.settings';

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Semua pengaturan: default config ditimpa nilai tersimpan.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config('nuqth.settings', []);

        return array_merge($defaults, $this->stored());
    }

    public function set(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        $this->flush();
    }

    public function flush(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
        DB::afterCommit(fn () => Cache::memo()->forget(self::CACHE_KEY));
    }

    /** Istilah yang dapat diatur, mis. istilah('santri') → "Santri" (SPEC §2 prinsip 6). */
    public function istilah(string $key): string
    {
        return (string) $this->get("istilah.{$key}", ucfirst($key));
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        // memo(): cache dibaca sekali per permintaan, bukan sekali per baris tabel (D-246).
        try {
            /** @var array<string, mixed> */
            return Cache::memo()->remember(self::CACHE_KEY, (int) config('nuqth.cache_ttl', 3600), fn (): array => Setting::query()
                ->get(['key', 'value'])
                ->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])
                ->all());
        } catch (QueryException) {
            // Tabel belum dimigrasi (instalasi baru): pakai default saja.
            return [];
        }
    }
}
