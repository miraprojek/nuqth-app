<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TautanSandi;
use App\Models\User;
use App\Notifications\Akun\TautanSetelUlangSandi;
use App\Support\Auth\GerbangMasuk;
use App\Support\Auth\PenentuIdentitas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Lupa kata sandi?" (Tahap 12A): kirim tautan atur-sandi sekali pakai (60 menit) ke email akun. Tamu, R1. Jawaban
 * generik; batas 3 permintaan / 15 menit per identitas+IP. Tautan memakai halaman `sandi.atur` (AturSandiDariTautan).
 * Tidak mengubah 2FA: setelah sandi baru, akun ber-TOTP tetap diminta kode aplikasi saat masuk.
 *
 * Input: identitas.
 */
final class MintaSetelUlangSandi extends Action
{
    public const PESAN = 'Bila akun terdaftar, tautan untuk mengatur ulang kata sandi sudah dikirim ke email akun.';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Minta tautan atur ulang sandi';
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
        $kunci = 'lupa-sandi:'.PenentuIdentitas::sidik($input['identitas']).'|'.$actor->ip;

        if (RateLimiter::tooManyAttempts($kunci, 3)) {
            throw ValidationException::withMessages(['identitas' => 'Terlalu banyak permintaan. Coba lagi dalam '.max(1, (int) ceil(RateLimiter::availableIn($kunci) / 60)).' menit.']);
        }

        RateLimiter::hit($kunci, 900);

        $user = PenentuIdentitas::cari($input['identitas']);

        if ($user === null || ! GerbangMasuk::boleh($user)) {
            return ActionResult::ok(message: self::PESAN, after: ['terkirim' => false]);
        }

        $tautan = self::kirimTautan($user);

        return ActionResult::ok(message: self::PESAN, subject: $tautan, after: ['terkirim' => true]);
    }

    /** Tautan sekali pakai baru (yang lama hangus), dikirim setelah transaksi selesai. */
    public static function kirimTautan(User $user): TautanSandi
    {
        TautanSandi::query()->where('user_id', $user->id)->where('tujuan', 'lupa_sandi')->whereNull('dipakai_pada')->update(['dipakai_pada' => now()]);

        $token = Str::random(48);
        $tautan = TautanSandi::query()->create([
            'user_id' => $user->id,
            'token_hash' => TautanSandi::hash($token),
            'tujuan' => 'lupa_sandi',
            'kedaluwarsa_pada' => now()->addMinutes(60),
        ]);

        DB::afterCommit(fn () => $user->notifyNow(new TautanSetelUlangSandi(route('sandi.atur', $token))));

        return $tautan;
    }
}
