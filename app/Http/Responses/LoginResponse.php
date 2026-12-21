<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Support\Auth\GerbangMasuk;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as KontrakLoginResponse;
use Illuminate\Http\RedirectResponse;

/** Tujuan setelah masuk lewat sandi (Tahap 12A): staf ke panel, santri/wali ke portal. */
final class LoginResponse implements KontrakLoginResponse
{
    public function toResponse($request): RedirectResponse
    {
        $user = $request->user();

        return redirect()->to($user instanceof User ? GerbangMasuk::tujuan($user) : route('portal'));
    }
}
