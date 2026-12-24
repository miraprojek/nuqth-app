{{-- Rel ikon + panel menu berkelompok (D-230). Satu DOM untuk desktop (panel melayang) dan HP (laci).
     Kerangka luar mengikuti filament-panels::livewire.sidebar: x-data filamentSidebar, #fi-main-sidebar, dan
     .fi-sidebar-nav dipakai perangkap fokus laci, store sidebar, serta tur. Isi: App\Filament\Support\MenuPanel.
     Buka/tutup memakai atribut hidden, bukan x-show: x-show baru berlaku di frame berikutnya, padahal posisi gulir
     ke menu aktif dihitung segera. --}}
@php
    use App\Filament\Pages\Ringkasan;
    use App\Filament\Support\IkonGaris;
    use App\Filament\Support\MenuPanel;
    use Filament\Support\Icons\Heroicon;
    use Filament\View\PanelsRenderHook;

    use function Filament\Support\generate_href_html;
    use function Filament\Support\generate_icon_html;
    use function Filament\Support\original_request;

    $pilar = MenuPanel::pilar();
    $terpilih = collect($pilar)->firstWhere('aktif', true) ?? ($pilar[0] ?? null);
    $beranda = Ringkasan::getUrl();
    $diBeranda = original_request()->routeIs(Ringkasan::getRouteName());
    $atur = [
        'kunci' => 'nq:menu:v1:'.auth()->id(),
        'pilar' => $terpilih['kunci'] ?? null,
        'daftar' => collect($pilar)->mapWithKeys(fn (array $p): array => [$p['kunci'] => [
            'label' => $p['label'],
            'jumlah' => $p['jumlah'],
            'sub' => collect($p['sub'])->pluck('buka', 'kunci')->all(),
        ]])->all(),
    ];
@endphp
<div>
    <div
        x-data="filamentSidebar({ hasTopNavigation: false, isSidebarCollapsibleOnDesktop: true, isSidebarFullyCollapsibleOnDesktop: false })"
        x-cloak="-lg"
        x-bind:class="{ 'fi-sidebar-open': $store.sidebar.isOpen }"
        x-bind:inert="isHidden"
        x-effect="focusInitialNavigation()"
        x-on:keydown.tab="handleTab($event)"
        x-on:keydown.escape.document="handleEscape($event)"
        id="fi-main-sidebar"
        class="fi-sidebar fi-main-sidebar"
    >
        <div class="nq-menu" x-data="nqMenu(@js($atur))" x-on:click.outside="klikLuar($event)" x-on:keydown.escape="esc($event)">
            <div class="nq-menu-merek">
                <a href="{{ $beranda }}"><x-filament-panels::logo /></a>
                <button type="button" class="nq-menu-tombol-ikon" x-on:click="$store.sidebar.close()" aria-label="Tutup menu">{!! IkonGaris::svg('tutup') !!}</button>
            </div>

            <nav class="fi-sidebar-nav nq-rel" aria-label="Navigasi utama">
                {{ \Filament\Support\Facades\FilamentView::renderHook(PanelsRenderHook::SIDEBAR_NAV_START) }}
                <a href="{{ $beranda }}" @class(['nq-rel-btn', 'nq-aktif' => $diBeranda]) aria-label="Ringkasan" x-tooltip="{ content: 'Ringkasan', placement: 'right', theme: $store.theme }" @if ($diBeranda) aria-current="page" @endif>
                    {{ generate_icon_html(Heroicon::OutlinedHome) }}
                </a>
                <span class="nq-rel-garis" aria-hidden="true"></span>
                @foreach ($pilar as $p)
                    <button
                        type="button"
                        data-nq-rel="{{ $p['kunci'] }}"
                        @class(['nq-rel-btn', 'nq-aktif' => $p['aktif']])
                        aria-label="{{ $p['label'] }}"
                        aria-controls="nq-menu-panel"
                        aria-expanded="false"
                        x-bind:aria-expanded="tampil('{{ $p['kunci'] }}') ? 'true' : 'false'"
                        x-tooltip="{ content: @js($p['label']), placement: 'right', theme: $store.theme }"
                        x-on:click="pilih('{{ $p['kunci'] }}', $el)"
                    >{{ generate_icon_html($p['ikon']) }}</button>
                @endforeach
                {{ \Filament\Support\Facades\FilamentView::renderHook(PanelsRenderHook::SIDEBAR_NAV_END) }}
            </nav>

            @if ($terpilih)
                <div
                    id="nq-menu-panel"
                    class="nq-menu-panel"
                    role="region"
                    aria-label="{{ $terpilih['label'] }}"
                    x-bind:aria-label="judul"
                    x-bind:class="{ 'nq-buka': $store.nqMenu.terbuka }"
                    x-on:keydown.down.prevent="geser(1)"
                    x-on:keydown.up.prevent="geser(-1)"
                    x-on:keydown.home="ujung($event, 0)"
                    x-on:keydown.end="ujung($event, -1)"
                >
                    <div class="nq-menu-kepala">
                        <div class="nq-menu-judul">
                            <div>
                                <p class="nq-menu-nama" x-text="judul">{{ $terpilih['label'] }}</p>
                                <p class="nq-menu-jumlah nq-angka" role="status" x-text="keterangan">{{ $terpilih['jumlah'] }} menu</p>
                            </div>
                            <button type="button" class="nq-menu-semua" x-bind:hidden="mencari" x-on:click="semua()" x-text="semuaTerbuka ? 'Tutup semua' : 'Buka semua'">Buka semua</button>
                            <button type="button" class="nq-menu-tombol-ikon nq-menu-tutup" x-on:click="tutup()" aria-label="Tutup panel menu">{!! IkonGaris::svg('tutup') !!}</button>
                        </div>
                        <div class="nq-menu-cari">
                            {!! IkonGaris::svg('cari') !!}
                            <input type="search" x-ref="cari" x-model="kueri" x-on:keydown.enter.prevent="bukaPertama()" placeholder="Cari menu…" aria-label="Cari menu" autocomplete="off" spellcheck="false">
                            <button type="button" class="nq-menu-tombol-ikon" hidden x-bind:hidden="!mencari" x-on:click="kueri = ''; $refs.cari.focus()" aria-label="Kosongkan pencarian">{!! IkonGaris::svg('tutup') !!}</button>
                        </div>
                    </div>

                    <div class="nq-menu-badan" x-ref="badan">
                        @foreach ($pilar as $p)
                            <section
                                class="nq-menu-pilar"
                                data-nq-pilar="{{ $p['kunci'] }}"
                                aria-label="{{ $p['label'] }}"
                                x-bind:hidden="!lihatPilar('{{ $p['kunci'] }}')"
                                x-bind:class="{ 'nq-dulu': $store.nqMenu.pilar === '{{ $p['kunci'] }}' }"
                            >
                                <p class="nq-menu-pilar-nama" hidden x-bind:hidden="!mencari">{{ $p['label'] }}</p>
                                @foreach ($p['sub'] as $s)
                                    <div class="nq-menu-sub" data-nq-sub="{{ $s['kunci'] }}" x-bind:hidden="!lihatSub('{{ $s['kunci'] }}')" @if ($s['aktif']) data-nq-menu-aktif @endif>
                                        <button
                                            type="button"
                                            class="nq-menu-sub-btn"
                                            data-nq-baris
                                            aria-controls="nq-sub-{{ $s['kunci'] }}"
                                            aria-expanded="{{ $s['buka'] ? 'true' : 'false' }}"
                                            x-bind:aria-expanded="terbuka('{{ $s['kunci'] }}') ? 'true' : 'false'"
                                            x-on:click="alih('{{ $s['kunci'] }}')"
                                        >
                                            <svg class="nq-menu-panah" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                                            <span class="nq-menu-sub-nama">
                                                {{ $s['label'] }}
                                            </span>
                                            @if ($s['aktif'])
                                                <span class="nq-menu-disini">Halaman ini</span>
                                            @endif
                                            @if ($s['badge'] > 0)
                                                <x-filament::badge :color="$s['warna']" size="sm" class="nq-angka"><span class="fi-sr-only">Perlu perhatian: </span>{{ $s['badge'] > 999 ? '999+' : $s['badge'] }}</x-filament::badge>
                                            @endif
                                            <span class="nq-menu-sub-jumlah nq-angka" x-bind:hidden="mencari"><span class="fi-sr-only">Jumlah menu: </span>{{ count($s['item']) }}</span>
                                        </button>
                                        <ul id="nq-sub-{{ $s['kunci'] }}" class="nq-menu-daftar" x-bind:hidden="!terbuka('{{ $s['kunci'] }}')">
                                            @foreach ($s['item'] as $i)
                                                @php($sini = $i->isActive())
                                                <li data-nq-item="{{ $i->getLabel() }} {{ $s['label'] }}" x-bind:hidden="!lihatItem($el)">
                                                    <a {{ generate_href_html($i->getUrl(), $i->shouldOpenUrlInNewTab()) }} {{ $i->getExtraAttributeBag()->class(['nq-menu-item']) }} data-nq-baris @if ($sini) aria-current="page" @endif>
                                                        {{ generate_icon_html($sini ? ($i->getActiveIcon() ?? $i->getIcon()) : $i->getIcon()) }}
                                                        <span>{{ $i->getLabel() }}</span>
                                                        @if (filled($badge = $i->getBadge()))
                                                            <x-filament::badge :color="$i->getBadgeColor($badge)" :tooltip="$i->getBadgeTooltip($badge)" size="sm" class="nq-angka">{{ $badge }}</x-filament::badge>
                                                        @endif
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                            </section>
                        @endforeach
                        <p class="nq-menu-kosong" hidden x-bind:hidden="!(mencari && cocok === 0)">Tidak ada menu yang cocok. Coba kata lain, atau pakai Ctrl+K untuk mencari data.</p>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <x-filament-actions::modals />
</div>
