<?php

namespace App\Actions\Komunikasi\BukuTamu;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BukuTamu;
use App\Models\PerangkatAbsen;
use App\Support\Telepon;

/**
 * Catat tamu: oleh petugas (`buku_tamu.catat`) atau sendiri di kiosk Buku Tamu (aktor perangkat). Nomor HP
 * dinormalisasi; tidak dipakai untuk siaran. R1. Input: nama, instansi?, phone?, keperluan, bertemu?, jumlah_orang?
 */
final class CatatTamu extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat tamu';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isPerangkat() || $actor->can('buku_tamu.catat');
    }

    public function prepare(array $input): array
    {
        if (array_key_exists('phone', $input)) {
            $input['phone'] = Telepon::untukValidasi($input['phone']);
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'instansi' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:'.Telepon::POLA],
            'keperluan' => ['required', 'string', 'max:255'],
            'bertemu' => ['nullable', 'string', 'max:150'],
            'jumlah_orang' => ['nullable', 'integer', 'between:1,100'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unit = $input['unit_id'] ?? ($actor->isPerangkat() ? PerangkatAbsen::query()->withoutGlobalScopes()->whereKey($actor->perangkatId)->value('unit_id') : null);
        $t = BukuTamu::query()->create([
            ...array_intersect_key($input, array_flip(['nama', 'instansi', 'phone', 'keperluan', 'bertemu'])),
            'jumlah_orang' => (int) ($input['jumlah_orang'] ?? 1), 'unit_id' => $unit, 'masuk_pada' => now(),
            'sumber' => $actor->isPerangkat() ? 'kiosk' : 'petugas',
        ]);

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: [], after: ['nama' => $t->nama, 'keperluan' => $t->keperluan, 'sumber' => $t->sumber],
            message: "Selamat datang, {$t->nama}. Silakan menunggu, petugas akan menghubungi Anda.");
    }
}
