{{-- Kapsul navigasi bawah portal santri/wali (UI v2 Sesi B, D-116; pola sama dengan NavigasiBawah admin, D-113).
     Item: [['label' => 'Beranda', 'url' => '…', 'ikon' => 'beranda', 'aktif' => true, 'sorot' => false], …] — maks. 5, ikon dari IkonGaris.
     `sorot` = tombol tengah Kuningan bertinta --on-gold (AI Tutor santri, D-118). Tidak merender apa pun bila item kosong. --}}
@props(['item' => []])
@if ($item !== [])
    <nav class="nq-portal-nav" aria-label="Navigasi portal" data-nq-tur="portal-navbawah">
        @foreach (array_slice($item, 0, 5) as $i)
            <a href="{{ $i['url'] }}" @class(['nq-aktif' => $i['aktif'] ?? false, 'nq-sorot' => $i['sorot'] ?? false]) @if ($i['aktif'] ?? false) aria-current="page" @endif>
                {!! \App\Filament\Support\IkonGaris::svg($i['ikon'] ?? 'beranda') !!}
                <span>{{ $i['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
