<?php

namespace App\Actions\Ai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\Settings;
use Closure;

/**
 * Ubah pengaturan AiGateway (Fase 12, D-128): urutan penyedia (utama + ≤ 3 cadangan), aktif/nonaktif AI Tutor & Pemandu,
 * kuota harian per fitur, anggaran bulanan (rupiah) dan batas per menit. Kunci API TIDAK pernah lewat sini — hanya `.env`.
 * R3: hanya manusia di panel (izin ai.atur).
 *
 * Input: urutan_penyedia?, tutor_aktif?, pemandu_aktif?, kuota_tutor_harian?, kuota_pemandu_harian?, kuota_bantuan_harian?,
 * anggaran_bulanan?, batas_per_menit?
 */
final class UbahPengaturanAi extends Action
{
    private const KUNCI = [
        'urutan_penyedia', 'tutor_aktif', 'pemandu_aktif', 'esai_aktif', 'kuota_tutor_harian', 'kuota_pemandu_harian',
        'kuota_bantuan_harian', 'kuota_esai_harian', 'anggaran_bulanan', 'batas_per_menit',
    ];

    public function __construct(private readonly Settings $settings) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah pengaturan AI';
    }

    public function permission(): string
    {
        return 'ai.atur';
    }

    public function prepare(array $input): array
    {
        if (is_string($input['urutan_penyedia'] ?? null)) {
            $daftar = array_values(array_unique(array_filter(array_map('trim', explode(',', strtolower($input['urutan_penyedia']))))));
            $input['urutan_penyedia'] = implode(',', $daftar);
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $penyedia = array_keys((array) config('nuqth_ai.penyedia', []));

        return [
            'urutan_penyedia' => ['sometimes', 'nullable', 'string', 'max:120', function (string $atribut, mixed $nilai, Closure $gagal) use ($penyedia): void {
                $daftar = array_filter(explode(',', (string) $nilai));
                if (count($daftar) > 4) {
                    $gagal('Maksimal 1 penyedia utama + 3 cadangan.');
                }
                foreach (array_diff($daftar, $penyedia) as $asing) {
                    $gagal("Penyedia \"{$asing}\" tidak dikenal.");
                }
            }],
            'tutor_aktif' => ['sometimes', 'boolean'],
            'pemandu_aktif' => ['sometimes', 'boolean'],
            'esai_aktif' => ['sometimes', 'boolean'],
            'kuota_esai_harian' => ['sometimes', 'integer', 'between:0,2000'],
            'kuota_tutor_harian' => ['sometimes', 'integer', 'between:0,500'],
            'kuota_pemandu_harian' => ['sometimes', 'integer', 'between:0,500'],
            'kuota_bantuan_harian' => ['sometimes', 'integer', 'between:0,500'],
            'anggaran_bulanan' => ['sometimes', 'integer', 'between:0,1000000000'],
            'batas_per_menit' => ['sometimes', 'integer', 'between:1,120'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $before = [];
        $after = [];

        foreach (self::KUNCI as $k) {
            if (! array_key_exists($k, $input)) {
                continue;
            }

            $nilai = match ($k) {
                'tutor_aktif', 'pemandu_aktif', 'esai_aktif' => (bool) $input[$k],
                'urutan_penyedia' => (string) ($input[$k] ?? ''),
                default => (int) $input[$k],
            };
            $lama = $this->settings->get("ai.{$k}");

            if ($lama === $nilai) {
                continue;
            }

            $before[$k] = $lama;
            $after[$k] = $nilai;
            $this->settings->set("ai.{$k}", $nilai);
        }

        return ActionResult::ok(data: ['diubah' => array_keys($after)], before: $before, after: $after,
            message: 'Pengaturan AI disimpan.', warnings: $after === [] ? ['Tidak ada perubahan.'] : []);
    }
}
