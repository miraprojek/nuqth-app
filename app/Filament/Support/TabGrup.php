<?php

namespace App\Filament\Support;

use App\Filament\Pages\Ringkasan;
use Filament\Navigation\NavigationItem;

/**
 * Tab pil grup di tengah topbar desktop (UI v2, SPEC v1.3 §15A.5, D-113): Ringkasan + satu tab per grup navigasi
 * yang punya minimal satu menu yang boleh diakses. Klik membuka menu pertama grup tersebut.
 * Sumber data = navigasi Filament yang sudah tersaring izin (tanpa daftar rute ganda).
 */
final class TabGrup
{
    /**
     * @return list<array{label: string, pendek: string, url: string, aktif: bool, grup: string}>
     */
    public static function daftar(): array
    {
        return once(function (): array {
            $tab = [];
            $adaAktif = false;

            foreach (filament()->getNavigation() as $group) {
                $case = GrupNavigasi::dariLabel($group->getLabel());
                $pertama = collect($group->getItems())->first(fn (mixed $item): bool => $item instanceof NavigationItem && filled($item->getUrl()));

                if ($case === null || ! $pertama instanceof NavigationItem) {
                    continue;
                }

                $aktif = $group->isActive();
                $adaAktif = $adaAktif || $aktif;

                $tab[] = [
                    'label' => $case->label(),
                    'pendek' => $case->labelPendek(),
                    'url' => (string) $pertama->getUrl(),
                    'aktif' => $aktif,
                    'grup' => $case->name,
                ];
            }

            if ($tab === []) {
                return [];
            }

            array_unshift($tab, [
                'label' => 'Ringkasan',
                'pendek' => 'Ringkasan',
                'url' => Ringkasan::getUrl(),
                'aktif' => ! $adaAktif && request()->routeIs(Ringkasan::getRouteName()),
                'grup' => 'Ringkasan',
            ]);

            return $tab;
        });
    }

    public static function render(): string
    {
        if (! auth()->check()) {
            return '';
        }

        return view('filament.shell.tab-grup', ['tab' => self::daftar()])->render();
    }
}
