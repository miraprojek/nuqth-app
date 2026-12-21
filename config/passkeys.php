<?php

use App\Models\User;
use App\Support\Auth\Passkey\OpsiDaftar;
use App\Support\Auth\Passkey\OpsiMasuk;
use App\Support\Auth\Passkey\PabrikSeremoni;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Models\Passkey;

/*
 * Sidik jari / wajah (WebAuthn) — Tahap 12A, D-133. Rute & controller bawaan paket TIDAK dipakai (paket langsung
 * login tanpa TOTP); alur kita lewat App\Http\Controllers\Auth\MasukPasskey + GerbangMasuk.
 */
return [
    'redirect_to_after_login' => '/admin',

    'actions' => [
        'generate_passkey_register_options' => OpsiDaftar::class,
        'store_passkey' => StorePasskeyAction::class,
        'generate_passkey_authentication_options' => OpsiMasuk::class,
        'find_passkey' => FindPasskeyToAuthenticateAction::class,
        'configure_ceremony_step_manager_factory' => PabrikSeremoni::class,
    ],

    'relying_party' => [
        'name' => env('APP_NAME', 'NUQTH'),
        // Kosong = host permintaan (App\Support\Auth\Passkey\RelyingParty).
        'id' => env('PASSKEY_RP_ID'),
        'icon' => null,
    ],

    'models' => [
        'passkey' => Passkey::class,
        'authenticatable' => User::class,
    ],
];
