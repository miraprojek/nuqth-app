<?php

namespace App\Livewire\TugasUjian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Menjalankan Action dari halaman tugas ujian dan menaruh hasilnya di `$kabar` (pesan berikon di atas layar). */
trait JalankanAksi
{
    /** @var array{jenis: string, teks: string}|null */
    public ?array $kabar = null;

    protected function actor(): Actor
    {
        /** @var User $user */
        $user = auth()->user();

        return Actor::fromUser($user, Channel::Web, request()->ip(), request()->userAgent());
    }

    /** @param  array<string, mixed>  $input */
    protected function aksi(Action $action, array $input): ?ActionResult
    {
        try {
            $hasil = app(ActionRunner::class)->run($action, $this->actor(), $input);
            $this->kabar = ['jenis' => 'ok', 'teks' => $hasil->message ?: 'Tersimpan.'];

            return $hasil;
        } catch (AuthorizationException) {
            $this->kabar = ['jenis' => 'danger', 'teks' => 'Anda tidak berwenang untuk tindakan ini.'];
        } catch (ValidationException $e) {
            $this->kabar = ['jenis' => 'danger', 'teks' => (string) collect($e->errors())->flatten()->first()];
        }

        return null;
    }
}
