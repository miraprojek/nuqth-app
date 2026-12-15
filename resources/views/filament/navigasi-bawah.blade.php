{{-- Bottom Navigation HP (SPEC §15A.5 B). Ikon garis + label teks; item aktif bertanda garis Toska. --}}
@php
    $ikon = [
        'beranda' => '<path d="M3.5 10.5 12 4l8.5 6.5V20a1 1 0 0 1-1 1h-5v-6h-5v6h-5a1 1 0 0 1-1-1z"/>',
        'absen' => '<rect x="4" y="4" width="16" height="17" rx="2"/><path d="M9 3v3M15 3v3M8.5 13.5l2.3 2.3 4.7-5"/>',
        'jurnal' => '<path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5zM5 19.5A1.5 1.5 0 0 0 6.5 21H19M9 7.5h6M9 11h4"/>',
        'wajah' => '<path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><circle cx="9.5" cy="10.5" r=".6"/><circle cx="14.5" cy="10.5" r=".6"/><path d="M9.5 15c1.4 1 3.6 1 5 0"/>',
        'tahfidz' => '<path d="M12 6.5C10 5 7 4.5 4 5v13c3-.5 6 0 8 1.5 2-1.5 5-2 8-1.5V5c-3-.5-6 0-8 1.5zM12 6.5v13"/>',
        'lainnya' => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
    ];
@endphp
<nav class="nq-navbawah" aria-label="Navigasi utama HP">
    @foreach ($item as $i)
        <a href="{{ $i['url'] }}" wire:navigate @class(['nq-aktif' => $i['aktif']]) @if ($i['aktif']) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ikon[$i['ikon']] !!}</svg>
            <span>{{ $i['label'] }}</span>
        </a>
    @endforeach
    <button type="button" x-data x-on:click="$store.sidebar.open()" aria-label="Menu lainnya">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">{!! $ikon['lainnya'] !!}</svg>
        <span>Lainnya</span>
    </button>
</nav>
