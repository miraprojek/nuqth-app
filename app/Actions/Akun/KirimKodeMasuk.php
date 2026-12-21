<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KodeMasuk;
use App\Notifications\Akun\KodeMasukEmail;
use App\Support\Auth\GerbangMasuk;
use App\Support\Auth\PenentuIdentitas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Kirim kode masuk 6 digit ke email akun (Tahap 12A, D-133). Tamu, R1. Jawaban selalu generik (tidak membocorkan
 * akun mana yang ada); kode hanya disimpan sebagai hash, 10 menit, kode lama dibatalkan. Batas 3 permintaan /
 * 10 menit per identitas+IP. Kode tidak pernah masuk hasil, audit, atau log.
 *
 * Input: identitas.
 */
final class KirimKodeMasuk extends Action
{
    public const PESAN = 'Bila akun terdaftar, kode 6 digit sudah dikirim ke email akun. Kode berlaku 10 menit.';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim kode masuk lewat email';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isAgent();
    }

    public function rules(array $input): array
    {
        return ['identitas' => ['required', 'string', 'max:150']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kunci = 'kode-masuk:'.PenentuIdentitas::sidik($input['identitas']).'|'.$actor->ip;

        if (RateLimiter::tooManyAttempts($kunci, 3)) {
            throw ValidationException::withMessages(['identitas' => 'Terlalu banyak permintaan kode. Coba lagi dalam '.max(1, (int) ceil(RateLimiter::availableIn($kunci) / 60)).' menit.']);
        }

        RateLimiter::hit($kunci, 600);

        $user = PenentuIdentitas::cari($input['identitas']);

        if ($user === null || ! GerbangMasuk::boleh($user)) {
            return ActionResult::ok(message: self::PESAN, after: ['terkirim' => false]);
        }

        KodeMasuk::query()->where('user_id', $user->id)->whereNull('dipakai_pada')->update(['dipakai_pada' => now()]);

        $kode = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $catatan = KodeMasuk::query()->create([
            'user_id' => $user->id,
            'kode_hash' => Hash::make($kode),
            'kedaluwarsa_pada' => now()->addMinutes(KodeMasuk::MENIT_BERLAKU),
            'ip' => $actor->ip,
        ]);

        DB::afterCommit(fn () => $user->notifyNow(new KodeMasukEmail($kode)));

        return ActionResult::ok(message: self::PESAN, subject: $catatan, after: ['terkirim' => true, 'kedaluwarsa_pada' => $catatan->kedaluwarsa_pada->toIso8601String()]);
    }
}
