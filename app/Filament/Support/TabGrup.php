<?php

namespace App\Filament\Support;

use App\Filament\Pages\Ringkasan;

/**
 * Tab pil grup di tengah topbar desktop (UI v2, SPEC v1.3 §15A.5, D-113): Ringkasan + satu tab per pilar yang punya
 * minimal satu menu yang boleh dibuka. Klik membuka panel menu pilar itu (D-230); tautannya menuju menu pertama
 * pilar untuk klik-tengah dan bila JavaScript mati.
 */
final class TabGrup
{
    /**
     * @return list<array{label: string, pendek: string, url: string, aktif: bool, grup: string}>
     */
    public static function daftar(): array
    {
        $tab = array_map(fn (array $p): array => [
            'label' => $p['label'],
            'pendek' => $p['pendek'],
            'url' => $p['url'],
            'aktif' => $p['aktif'],
            'grup' => $p['kunci'],
        ], MenuPanel::pilar());

        if ($tab === []) {
            return [];
        }

        $adaAktif = in_array(true, array_column($tab, 'aktif'), true);

        return [[
            'label' => 'Ringkasan',
            'pendek' => 'Ringkasan',
            'url' => Ringkasan::getUrl(),
            'aktif' => ! $adaAktif && request()->routeIs(Ringkasan::getRouteName()),
            'grup' => 'Ringkasan',
        ], ...$tab];
    }

    public static function render(): string
    {
        if (! auth()->check()) {
            return '';
        }

        return view('filament.shell.tab-grup', ['tab' => self::daftar()])->render();
    }
}
