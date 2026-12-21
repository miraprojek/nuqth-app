<?php

namespace App\Support\Auth\Passkey;

use Spatie\LaravelPasskeys\Actions\ConfigureCeremonyStepManagerFactoryAction;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;

/** `localhost` boleh tanpa HTTPS (pengembangan lokal); domain lain wajib HTTPS (aturan WebAuthn). */
final class PabrikSeremoni extends ConfigureCeremonyStepManagerFactoryAction
{
    public function execute(): CeremonyStepManagerFactory
    {
        $pabrik = new CeremonyStepManagerFactory;
        $pabrik->setSecuredRelyingPartyId(['localhost']);

        return $pabrik;
    }
}
