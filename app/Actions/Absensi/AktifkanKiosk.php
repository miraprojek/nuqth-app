<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PerangkatAbsen;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tablet (kiosk absen, layar bel, buku tamu — Fase 8) membuka tautan aktivasi sekali pakai → mendapat token kiosk (disimpan di cookie terenkripsi). R1.
 * Aktor = perangkat pemilik kode (dicari pemanggil dari hash kode).
 *
 * Input: kode.
 */
final class AktifkanKiosk extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Aktifkan tablet kiosk';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isPerangkat();
    }

    public function rules(array $input): array
    {
        return ['kode' => ['required', 'string', 'max:100']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $perangkat = PerangkatAbsen::query()->withoutGlobalScopes()->whereNull('deleted_at')->findOrFail((int) $actor->perangkatId);
        $sah = $perangkat->jenis->berlayar()
            && $perangkat->aktif
            && $perangkat->kode_aktivasi_hash !== null
            && hash_equals($perangkat->kode_aktivasi_hash, PerangkatAbsen::hashToken((string) $input['kode']))
            && $perangkat->kode_aktivasi_kedaluwarsa?->isFuture();

        if (! $sah) {
            throw ValidationException::withMessages(['kode' => 'Tautan aktivasi tidak berlaku atau sudah kedaluwarsa. Minta tautan baru dari admin.']);
        }

        $token = 'nqk_'.Str::random(40);
        $perangkat->forceFill([
            'token_hash' => PerangkatAbsen::hashToken($token),
            'kode_aktivasi_hash' => null,
            'kode_aktivasi_kedaluwarsa' => null,
            'terakhir_aktif' => now(),
        ])->save();

        return ActionResult::ok(
            data: ['id' => $perangkat->id, 'token' => $token],
            subject: $perangkat,
            before: ['diaktifkan' => false],
            after: ['diaktifkan' => true],
            message: "Kiosk {$perangkat->nama} aktif.",
        );
    }
}
