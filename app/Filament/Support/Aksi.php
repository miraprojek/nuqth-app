<?php

namespace App\Filament\Support;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\User;
use Filament\Notifications\Notification;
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

    public static function beritahuGagal(string $pesan): void
    {
        Notification::make()
            ->title('Tindakan tidak dijalankan')
            ->body($pesan)
            ->danger()
            ->send();
    }
}
