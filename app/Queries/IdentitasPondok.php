<?php

namespace App\Queries;

use App\Models\Yayasan;
use App\Support\Settings;
use Illuminate\Support\Str;

/**
 * Memeriksa kelengkapan identitas pondok untuk banner "identitas belum lengkap" (SPEC §17 Fase 1).
 */
final class IdentitasPondok
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Label field wajib yang belum diisi, mis. ['Logo', 'Alamat'].
     *
     * @return list<string>
     */
    public function belumLengkap(): array
    {
        /** @var array<string, string> $wajib */
        $wajib = (array) config('nuqth.identitas_wajib', []);
        /** @var array<string, mixed> $bawaan */
        $bawaan = (array) config('nuqth.settings', []);
        $yayasan = null;
        $kurang = [];

        foreach ($wajib as $key => $label) {
            if (str_starts_with($key, 'yayasan.')) {
                $yayasan ??= Yayasan::query()->oldest('id')->first();
                $nilai = $yayasan?->getAttribute(Str::after($key, 'yayasan.'));
            } else {
                $nilai = $this->settings->get($key);

                // Nama bawaan instalasi dianggap belum diisi.
                if ($key === 'pondok.nama' && $nilai === ($bawaan[$key] ?? null)) {
                    $nilai = null;
                }
            }

            if (blank($nilai)) {
                $kurang[] = $label;
            }
        }

        return $kurang;
    }

    public function lengkap(): bool
    {
        return $this->belumLengkap() === [];
    }
}
