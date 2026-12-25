{{-- Akses Cepat (UI v2, SPEC v1.3 §15A.5): HP = grid 4×2 di bawah header melengkung; desktop = kartu bento.
     Ikon dari App\Filament\Support\IkonGaris (dipakai juga kapsul navigasi bawah). --}}
<x-filament-widgets::widget class="nq-hero-widget">
    @if ($pintasan = $this->pintasan())
        <nav class="nq-akses" aria-label="Akses cepat" data-nq-muncul style="--i:2" data-nq-tur="ringkasan-akses">
            <header class="nq-akses-kepala"><h2 class="nq-label-kapital">Akses cepat</h2></header>
            <ul class="nq-akses-grid">
                @foreach ($pintasan as $p)
                    <li>
                        <a href="{{ $p['url'] }}" wire:navigate @class(['nq-akses-ubin', 'nq-akses-emas' => $p['aksen'] || $p['ikon'] === 'keuangan'])>
                            <span class="nq-akses-ikon">{!! \App\Filament\Support\IkonGaris::svg($p['ikon']) !!}</span>
                            <span class="nq-akses-label">{{ $p['label'] }}<small>{{ $p['ket'] }}</small></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif
</x-filament-widgets::widget>
