<?php

namespace App\Support\Auth\Passkey;

use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Support\Config;
use Spatie\LaravelPasskeys\Support\Serializer;
use Webauthn\PublicKeyCredentialRequestOptions;

/** Opsi masuk passkey dengan verifikasi pengguna WAJIB (sidik jari/wajah/PIN perangkat, bukan sekadar sentuh). */
final class OpsiMasuk extends GeneratePasskeyAuthenticationOptionsAction
{
    public function execute(): string
    {
        $opsi = Serializer::make()->toJson(new PublicKeyCredentialRequestOptions(
            challenge: Str::random(32),
            rpId: Config::getRelyingPartyId(),
            allowCredentials: [],
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: 60_000,
        ));

        Session::put('passkey-authentication-options', $opsi);

        return $opsi;
    }
}
