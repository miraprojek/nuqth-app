<?php

namespace App\Filament\Concerns;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Halaman Filament tidak berisi logika bisnis: semua penulisan lewat ActionRunner (SPEC §2 prinsip 1).
 */
trait RunsActions
{
    protected function webActor(): Actor
    {
        /** @var User $user */
        $user = auth()->user();

        return Actor::fromUser($user, Channel::Web, request()->ip(), request()->userAgent());
    }

    /**
     * Jalankan Action atas nama user yang sedang login.
     *
     * @param  array<string, mixed>  $input
     * @param  string  $inputPrefix  awalan kunci error dari Action yang dipetakan ke $statePrefix
     * @param  string  $statePrefix  statePath form Filament
     */
    protected function runAction(Action $action, array $input, string $inputPrefix = '', string $statePrefix = 'data'): ActionResult
    {
        try {
            $result = app(ActionRunner::class)->run($action, $this->webActor(), $input);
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
            Notification::make()
                ->title('Tindakan tidak dijalankan')
                ->body($result->message)
                ->danger()
                ->send();
        }

        return $result;
    }
}
