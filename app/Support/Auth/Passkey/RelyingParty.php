<?php

namespace App\Support\Auth\Passkey;

use Illuminate\Http\Request;

/**
 * ID relying party WebAuthn: `PASSKEY_RP_ID` bila diisi, selain itu host permintaan (agar localhost & domain
 * produksi sama-sama jalan). Mengembalikan alasan jujur bila passkey tidak mungkin dipakai di alamat ini.
 */
final class RelyingParty
{
    public static function siapkan(Request $request): ?string
    {
        $host = $request->getHost();
        $id = (string) (config('passkeys.relying_party.id') ?: $host);

        if (filter_var($id, FILTER_VALIDATE_IP) !== false) {
            return 'Sidik jari/wajah membutuhkan alamat berupa nama domain (mis. localhost atau domain pondok), bukan alamat IP.';
        }

        if (! $request->isSecure() && $host !== 'localhost') {
            return 'Sidik jari/wajah hanya bisa dipakai lewat HTTPS (atau localhost saat pengembangan).';
        }

        config(['passkeys.relying_party.id' => $id, 'passkeys.relying_party.name' => (string) pengaturan('pondok.nama', config('app.name'))]);

        return null;
    }
}
