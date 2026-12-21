<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KodeMasuk;
use App\Support\Auth\GerbangMasuk;
use App\Support\Auth\PenentuIdentitas;
use Illuminate\Support\Facades\Hash;

/**
 * Cocokkan kode masuk email (Tahap 12A, D-133). Tamu, R1. Sekali pakai, kedaluwarsa 10 menit, maksimal 5 percobaan
 * per kode (setelah itu kode hangus). Berhasil → `data.user_id`; pemanggil tetap wajib meminta TOTP bila akun ber-2FA
 * (lewat `GerbangMasuk::lanjutkan`). Pesan gagal generik. Input `otp` tidak pernah tercatat (Masker).
 *
 * Input: identitas, otp.
 */
final class VerifikasiKodeMasuk extends Action
{
    public const PESAN_GAGAL = 'Kode tidak cocok atau sudah tidak berlaku. Minta kode baru bila perlu.';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Verifikasi kode masuk email';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isAgent();
    }

    public function prepare(array $input): array
    {
        return [...$input, 'otp' => preg_replace('/\D+/', '', (string) ($input['otp'] ?? ''))];
    }

    public function rules(array $input): array
    {
        return [
            'identitas' => ['required', 'string', 'max:150'],
            'otp' => ['required', 'digits:6'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = PenentuIdentitas::cari($input['identitas']);
        $catatan = $user === null ? null : KodeMasuk::query()
            ->where('user_id', $user->id)->whereNull('dipakai_pada')->where('kedaluwarsa_pada', '>', now())
            ->latest('id')->lockForUpdate()->first();

        if ($user === null || $catatan === null || ! GerbangMasuk::boleh($user)) {
            return ActionResult::rejected(self::PESAN_GAGAL);
        }

        if (! Hash::check($input['otp'], $catatan->kode_hash)) {
            $catatan->percobaan++;
            if ($catatan->percobaan >= KodeMasuk::MAKS_PERCOBAAN) {
                $catatan->dipakai_pada = now(); // hangus
            }
            $catatan->save();

            return ActionResult::rejected(self::PESAN_GAGAL);
        }

        $catatan->update(['dipakai_pada' => now()]);

        return ActionResult::ok(data: ['user_id' => $user->id], subject: $catatan, after: ['dipakai' => true], message: 'Kode cocok.');
    }
}
