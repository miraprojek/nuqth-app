@php
    $ikon = [
        'absen' => '<rect x="4" y="4" width="16" height="17" rx="2"/><path d="M9 3v3M15 3v3M8.5 13.5l2.3 2.3 4.7-5"/>',
        'kelas' => '<path d="M3 10.5 12 5l9 5.5M5 10v8.5h14V10"/><path d="M10 18.5v-4h4v4"/>',
        'lokasi' => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
        'izin' => '<path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M14 3v5h5M9 13h6M9 16.5h4"/>',
        'laporan' => '<path d="M4 20h16M7 16V10M12 16V6M17 16v-4"/>',
        'santri' => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
    ];
    $user = auth()->user();
@endphp
<x-filament-widgets::widget>
    <div class="nq" data-nq-showcase>
        <section class="nq-hero">
            <svg class="nq-hero-hiasan" viewBox="0 0 100 100" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true">
                <g transform="translate(50 50)">
                    <rect x="-30" y="-30" width="60" height="60" /><rect x="-30" y="-30" width="60" height="60" transform="rotate(45)" />
                    <rect x="-18" y="-18" width="36" height="36" /><rect x="-18" y="-18" width="36" height="36" transform="rotate(45)" />
                </g>
            </svg>
            <div class="nq-hero-salam" data-nq-muncul style="--i:0">{{ $this->salam() }}, {{ $user?->name }}</div>
            <div class="nq-hero-judul" data-nq-muncul style="--i:1">{{ pengaturan('pondok.nama', config('app.name')) }}</div>
            <div class="nq-hero-tanggal nq-angka" data-nq-muncul style="--i:2">{{ now()->translatedFormat('l, j F Y') }}</div>
        </section>

        @if ($pintasan = $this->pintasan())
            <nav class="nq-pintasan" aria-label="Pintasan">
                @foreach ($pintasan as $p)
                    <a href="{{ $p['url'] }}" wire:navigate data-nq-muncul style="--i:{{ $loop->index + 3 }}">
                        <span class="nq-pintasan-ikon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ikon[$p['ikon']] !!}</svg></span>
                        <span>{{ $p['label'] }}<small>{{ $p['ket'] }}</small></span>
                    </a>
                @endforeach
            </nav>
        @endif
    </div>
</x-filament-widgets::widget>
