<?php

namespace App\Support;

use App\Models\FeatureFlag;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Modul yang dapat dinyalakan/dimatikan (SPEC §6, §7.1).
 *
 * Urutan: baris khusus unit → baris global (unit_id null) → default config('nuqth.modules').
 * Penulisan dari UI/API/MCP harus lewat Action Sistem\UbahModulAktif.
 */
final class FeatureFlags
{
    private const CACHE_KEY = 'nuqth.feature_flags';

    public function enabled(string $key, ?int $unitId = null): bool
    {
        $module = $this->module($key);
        $rows = $this->rows();

        if ($unitId !== null && array_key_exists("{$key}|{$unitId}", $rows)) {
            return $rows["{$key}|{$unitId}"];
        }

        if (array_key_exists("{$key}|", $rows)) {
            return $rows["{$key}|"];
        }

        return (bool) $module['default'];
    }

    public function set(string $key, bool $enabled, ?int $unitId = null): FeatureFlag
    {
        $this->module($key);

        $flag = FeatureFlag::query()->updateOrCreate(
            ['key' => $key, 'unit_id' => $unitId],
            ['enabled' => $enabled],
        );

        $this->flush();

        return $flag;
    }

    /**
     * Status semua modul untuk satu unit (atau global).
     *
     * @return array<string, bool>
     */
    public function all(?int $unitId = null): array
    {
        return collect($this->modules())
            ->mapWithKeys(fn (array $module, string $key): array => [$key => $this->enabled($key, $unitId)])
            ->all();
    }

    /**
     * @return array<string, array{label: string, description: string, default: bool}>
     */
    public function modules(): array
    {
        /** @var array<string, array{label: string, description: string, default: bool}> */
        return config('nuqth.modules', []);
    }

    public function flush(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
        DB::afterCommit(fn () => Cache::memo()->forget(self::CACHE_KEY));
    }

    /**
     * @return array{label: string, description: string, default: bool}
     */
    private function module(string $key): array
    {
        return $this->modules()[$key] ?? throw new InvalidArgumentException("Modul tidak dikenal: {$key}");
    }

    /**
     * @return array<string, bool> kunci "modul|unit_id"
     */
    private function rows(): array
    {
        // memo(): cache dibaca sekali per permintaan, bukan sekali per baris tabel (D-246).
        try {
            /** @var array<string, bool> */
            return Cache::memo()->remember(self::CACHE_KEY, (int) config('nuqth.cache_ttl', 3600), fn (): array => FeatureFlag::query()
                ->get(['key', 'unit_id', 'enabled'])
                ->mapWithKeys(fn (FeatureFlag $flag): array => ["{$flag->key}|{$flag->unit_id}" => $flag->enabled])
                ->all());
        } catch (QueryException) {
            return [];
        }
    }
}
