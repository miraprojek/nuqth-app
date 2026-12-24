<?php

namespace App\Filament\Support;

use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Pages\Page;
use Filament\Resources\Resource as ResourcePanel;
use Filament\Support\Icons\Heroicon;

use function Filament\Support\original_request;

/**
 * Isi panel menu pengguna aktif: pilar → sub-kelompok → item (D-230). Dipakai rel, panel menu, laci HP, dan tab topbar.
 * Item dibaca langsung dari tiap kelas, bukan dari filament()->getNavigation(): Filament membuang item yang menu
 * induknya tidak boleh dibuka, padahal itemnya sendiri boleh.
 *
 * @phpstan-type Sub array{kunci: string, label: string, aktif: bool, buka: bool, badge: int, warna: string, item: list<NavigationItem>}
 * @phpstan-type Pilar array{kunci: string, label: string, pendek: string, ikon: Heroicon, aktif: bool, jumlah: int, url: string, sub: list<Sub>}
 */
final class MenuPanel
{
    /** Pilar dengan menu sebanyak ini atau kurang terbuka semua secara bawaan. */
    public const BATAS_SEDIKIT = 10;

    /** Warna badge dari paling genting. */
    private const GENTING = ['danger', 'warning', 'info', 'success'];

    /** @return list<Pilar> hanya pilar yang punya menu untuk pengguna aktif */
    public static function pilar(): array
    {
        // Kunci memo: pengguna dan halaman, supaya tidak terbawa ke pengguna atau halaman lain dalam satu proses.
        $kunci = [auth()->id(), original_request()->path()];

        return once(fn (): array => self::susun($kunci));
    }

    /**
     * @param  list<NavigationItem>  $item
     * @return array{int, string} jumlah dan warna paling genting
     */
    public static function ringkasBadge(array $item): array
    {
        $jumlah = 0;
        $warna = [];

        foreach ($item as $i) {
            $n = (int) $i->getBadge();
            if ($n > 0) {
                $jumlah += $n;
                $warna[] = $i->getBadgeColor($i->getBadge());
            }
        }

        foreach (self::GENTING as $w) {
            if (in_array($w, $warna, true)) {
                return [$jumlah, $w];
            }
        }

        return [$jumlah, 'primary'];
    }

    /**
     * @param  array{int|string|null, string}  $kunci
     * @return list<Pilar>
     */
    private static function susun(array $kunci): array
    {
        $hasil = [];

        foreach (GrupNavigasi::cases() as $pilar) {
            $sub = [];

            foreach (SubNavigasi::cases() as $s) {
                if ($s->pilar() === $pilar) {
                    $sub[] = self::sub($s->name, $s->label(), $s->kelas());
                }
            }
            $sub[] = self::sub($pilar->name.'Lainnya', 'Lainnya', self::belumDipetakan($pilar));
            $sub = array_values(array_filter($sub));

            if ($sub === []) {
                continue;
            }

            $jumlah = array_sum(array_map(fn (array $s): int => count($s['item']), $sub));
            $aktif = in_array(true, array_column($sub, 'aktif'), true);

            foreach ($sub as $n => $s) {
                $sub[$n]['buka'] = $jumlah <= self::BATAS_SEDIKIT || ($aktif ? $s['aktif'] : $n < 2);
            }

            $hasil[] = [
                'kunci' => $pilar->name,
                'label' => $pilar->label(),
                'pendek' => $pilar->labelPendek(),
                'ikon' => $pilar->ikon(),
                'aktif' => $aktif,
                'jumlah' => $jumlah,
                'url' => (string) $sub[0]['item'][0]->getUrl(),
                'sub' => $sub,
            ];
        }

        return $hasil;
    }

    /**
     * @param  list<class-string<Page>|class-string<ResourcePanel>>  $kelas
     * @return Sub|null null bila tidak ada menu yang boleh dibuka
     */
    private static function sub(string $kunci, string $label, array $kelas): ?array
    {
        $item = [];

        foreach ($kelas as $k) {
            if ($k::shouldRegisterNavigation() && $k::canAccess()) {
                array_push($item, ...array_values($k::getNavigationItems()));
            }
        }

        if ($item === []) {
            return null;
        }

        [$badge, $warna] = self::ringkasBadge($item);

        return [
            'kunci' => $kunci,
            'label' => $label,
            'aktif' => array_any($item, fn (NavigationItem $i): bool => $i->isActive()),
            'buka' => false,
            'badge' => $badge,
            'warna' => $warna,
            'item' => $item,
        ];
    }

    /**
     * Jaring pengaman: menu yang lupa didaftarkan di SubNavigasi tetap tampil, bukan hilang diam-diam.
     *
     * @return list<class-string<Page>|class-string<ResourcePanel>>
     */
    private static function belumDipetakan(GrupNavigasi $pilar): array
    {
        $panel = filament()->getCurrentOrDefaultPanel();
        $peta = array_merge(...array_map(fn (SubNavigasi $s): array => $s->kelas(), SubNavigasi::cases()));

        return array_values(array_filter(
            array_diff([...$panel->getPages(), ...$panel->getResources()], $peta),
            fn (string $k): bool => ! is_a($k, Dashboard::class, true) && $k::getNavigationGroup() === $pilar,
        ));
    }
}
