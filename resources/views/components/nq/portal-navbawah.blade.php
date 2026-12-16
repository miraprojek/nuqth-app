{{-- Kapsul navigasi bawah portal santri/wali (UI v2 Sesi B, D-116; pola sama dengan NavigasiBawah admin, D-113).
     Item: [['label' => 'Beranda', 'url' => '…', 'ikon' => 'beranda', 'aktif' => true], …] — maks. 5, ikon dari IkonGaris.
     Tidak merender apa pun bila item kosong: Fase 10 tinggal mengisi, tanpa route/menu baru sekarang. --}}
@props(['item' => []])
@if ($item !== [])
    <nav class="nq-portal-nav" aria-label="Navigasi portal">
        @foreach (array_slice($item, 0, 5) as $i)
            <a href="{{ $i['url'] }}" @class(['nq-aktif' => $i['aktif'] ?? false]) @if ($i['aktif'] ?? false) aria-current="page" @endif>
                {!! \App\Filament\Support\IkonGaris::svg($i['ikon'] ?? 'beranda') !!}
                <span>{{ $i['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
