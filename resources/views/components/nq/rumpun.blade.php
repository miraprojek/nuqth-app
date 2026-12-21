{{-- Badge jalur/rumpun (Tahap 12B): SELALU ikon + teks. Terima TipeRombel atau RumpunMapel. Rombel → "Pondok / TMI" | "Formal". --}}
@props(['nilai'])
@php
    $jenis = match ($nilai) {
        \App\Enums\TipeRombel::PondokTmi, \App\Enums\RumpunMapel::KepesantrenanTmi => 'pondok',
        \App\Enums\RumpunMapel::KejuruanFormal => 'kejuruan',
        default => 'formal',
    };
    $label = ['pondok' => 'Pondok / TMI', 'formal' => 'Formal', 'kejuruan' => 'Kejuruan'][$jenis];
@endphp
<span {{ $attributes->class(['nq-rumpun', "nq-rumpun-{$jenis}"]) }}><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">@switch($jenis)@case('pondok')<path d="M16 12.2A6.8 6.8 0 1 1 8.2 3.6a5.4 5.4 0 0 0 7.8 8.6Z"/>@break @case('kejuruan')<circle cx="10" cy="10" r="2.6"/><path d="M10 2.8v2.4M10 14.8v2.4M2.8 10h2.4M14.8 10h2.4M4.9 4.9l1.7 1.7M13.4 13.4l1.7 1.7M4.9 15.1l1.7-1.7M13.4 6.6l1.7-1.7"/>@break @default<rect x="3.2" y="4" width="13.6" height="12.4" rx="2"/><path d="M3.2 8h13.6M7.4 11.6h5.2"/>@endswitch</svg>{{ $label }}</span>
