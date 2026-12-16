{{-- Empty State (SPEC §15A.6 butir 3): ikon garis Zamrud, 1 kalimat, maks. 1 tombol aksi primer. --}}
@props([
    'judul' => null,
    'aksi' => null,
    'url' => null,
    'ikon' => 'kosong',
])
@php
    $ikonSvg = [
        'kosong' => '<path d="M4 13.5 6.5 6h11l2.5 7.5V19a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1z"/><path d="M4 13.5h4.5l1 2h5l1-2H20"/>',
        'kalender' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/>',
        'centang' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.3 2.3 4.7-5"/>',
        'orang' => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        'kamera' => '<path d="M4 8.5A1.5 1.5 0 0 1 5.5 7h2l1.5-2h6l1.5 2h2A1.5 1.5 0 0 1 20 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 17.5z"/><circle cx="12" cy="13" r="3.2"/>',
        'lokasi' => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
        'peringatan' => '<path d="M12 3.5 21 19H3z"/><path d="M12 9.5v4.5M12 16.8h.01"/>',
    ][$ikon] ?? '';
@endphp
<div {{ $attributes->class('nq-kosong') }}>
    <div class="nq-kosong-ikon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $ikonSvg !!}</svg>
    </div>
    @if ($judul)
        <div class="nq-kosong-judul">{{ $judul }}</div>
    @endif
    <div class="nq-kosong-teks">{{ $slot }}</div>
    @if ($aksi && $url)
        <a href="{{ $url }}" class="nq-tombol nq-tombol-utama" wire:navigate>{{ $aksi }}</a>
    @endif
</div>
