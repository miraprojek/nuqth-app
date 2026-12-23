<?php

namespace App\Filament\Support;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\User;
use App\Support\AksesUnit;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Penghubung UI Filament → ActionRunner (SPEC §2 prinsip 1). Halaman tidak berisi logika bisnis.
 */
final class Aksi
{
    public static function actor(): Actor
    {
        /** @var User $user */
        $user = auth()->user();

        return Actor::fromUser($user, Channel::Web, request()->ip(), request()->userAgent());
    }

    /**
     * Jalankan Action atas nama user yang login. Galat validasi dipetakan ke field form:
     * kunci `<inputPrefix>x` menjadi `<statePrefix>.x`.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public static function jalankan(Action $action, array $input, string $inputPrefix = '', string $statePrefix = 'data', bool $dryRun = false): ActionResult
    {
        try {
            $result = app(ActionRunner::class)->run($action, self::actor(), $input, $dryRun);
        } catch (ValidationException $e) {
            $errors = collect($e->errors())->mapWithKeys(function (array $messages, string $key) use ($inputPrefix, $statePrefix): array {
                $field = $inputPrefix !== '' && str_starts_with($key, $inputPrefix)
                    ? substr($key, strlen($inputPrefix))
                    : $key;

                return [$statePrefix.'.'.$field => $messages];
            });

            throw ValidationException::withMessages($errors->all());
        }

        if (! $result->isOk()) {
            self::beritahuGagal((string) $result->message);
        }

        return $result;
    }

    /**
     * Untuk tombol/modal tabel: semua kegagalan ditampilkan sebagai notifikasi, bukan exception.
     *
     * @param  array<string, mixed>  $input
     */
    public static function jalankanAtauBeritahu(Action $action, array $input, ?string $judulSukses = null): ?ActionResult
    {
        try {
            $result = app(ActionRunner::class)->run($action, self::actor(), $input);
        } catch (ValidationException $e) {
            self::beritahuGagal(implode(' ', Arr::flatten($e->errors())));

            return null;
        } catch (AuthorizationException $e) {
            self::beritahuGagal($e->getMessage());

            return null;
        }

        if (! $result->isOk()) {
            self::beritahuGagal((string) $result->message);

            return null;
        }

        Notification::make()
            ->title($result->warnings !== [] ? $result->warnings[0] : ($judulSukses ?? $result->message ?? 'Tersimpan'))
            ->success()
            ->send();

        return $result;
    }

    /**
     * Untuk modal aksi Filament: gagal → notifikasi dan modal tetap terbuka (isian tidak hilang).
     *
     * @param  array<string, mixed>  $input
     *
     * @throws Halt
     */
    public static function modal(Action $action, array $input, ?string $judulSukses = null): ActionResult
    {
        return self::jalankanAtauBeritahu($action, $input, $judulSukses) ?? throw new Halt;
    }

    /**
     * Isian form → input Action: enum menjadi nilai mentahnya, kosong/null dibuang.
     * (Select dengan options(Enum::class) mengembalikan objek enum.)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function polos(array $data): array
    {
        return array_filter(
            array_map(fn (mixed $v): mixed => $v instanceof \BackedEnum ? $v->value : $v, $data),
            fn (mixed $v): bool => $v !== null && $v !== '',
        );
    }

    /** Pengguna yang login memegang izin ini (untuk visibilitas tombol; otorisasi tetap di Action). */
    public static function bisa(string $izin): bool
    {
        return auth()->user()?->can($izin) ?? false;
    }

    /** Izin dan cakupan unit data (null = tingkat pondok), untuk visibilitas tombol per baris. */
    public static function bisaDiUnit(string $izin, ?int $unitId): bool
    {
        return self::bisa($izin) && AksesUnit::boleh(self::actor(), $unitId);
    }

    public static function beritahuGagal(string $pesan): void
    {
        Notification::make()
            ->title('Tindakan tidak dijalankan')
            ->body($pesan)
            ->danger()
            ->send();
    }
}
