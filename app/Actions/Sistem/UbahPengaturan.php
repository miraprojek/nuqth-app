<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\Settings;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Mengubah pengaturan pondok (identitas & istilah). SPEC §6.15.
 *
 * R3: mengubah pengaturan tidak boleh dilakukan AI agent.
 */
final class UbahPengaturan extends Action
{
    public function __construct(private readonly Settings $settings) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah pengaturan pondok';
    }

    public function permission(): string
    {
        return 'pengaturan.update';
    }

    /**
     * Input bertingkat sesuai awalan kunci, mis. ['values' => ['istilah' => ['santri' => 'Siswa']]].
     */
    public function rules(): array
    {
        $groups = collect(array_keys((array) config('nuqth.settings', [])))
            ->groupBy(fn (string $key): string => Str::before($key, '.'))
            ->map(fn (Collection $keys): string => $keys->map(fn (string $key): string => Str::after($key, '.'))->implode(','));

        $rules = ['values' => ['required', 'array:'.$groups->keys()->implode(',')]];

        foreach ($groups as $group => $subKeys) {
            $rules["values.{$group}"] = ['sometimes', 'array:'.$subKeys];
            $rules["values.{$group}.*"] = ['nullable', 'string', 'max:500'];
        }

        $rules['values.istilah.*'] = ['required', 'string', 'max:50'];
        $rules['values.pondok.nama'] = ['sometimes', 'required', 'string', 'max:150'];
        $rules['values.pondok.email'] = ['nullable', 'email', 'max:150'];

        return $rules;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var array<string, mixed> $values */
        $values = Arr::dot((array) $input['values']);

        $before = [];
        $after = [];

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                continue;
            }

            // Pengaturan teks: kosong disimpan sebagai '' (form mengirim null untuk isian kosong).
            $value ??= '';
            $current = $this->settings->get($key) ?? '';

            if ($current === $value) {
                continue;
            }

            $before[$key] = $current;
            $after[$key] = $value;
            $this->settings->set($key, $value);
        }

        return ActionResult::ok(
            data: ['changed' => array_keys($after)],
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
