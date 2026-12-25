{{-- Kapsul navigasi bawah gelap melayang (UI v2, SPEC v1.3 §15A.5 B, D-113). Ikon garis + label teks;
     item aktif = pil Emerald Teal berikon emas terang (--nq-nav-aktif). Tombol non-tautan memakai aria-label; aksinya di admin.js. --}}
@php
    $aksi = [
        'cari' => 'nqBukaCari()',
        'notifikasi' => 'nqBukaNotifikasi()',
        'menu' => '$store.sidebar.open()',
    ];
    $aria = [
        'cari' => 'Cari menu dan data',
        'notifikasi' => 'Buka notifikasi',
        'menu' => 'Menu lainnya',
    ];
@endphp
<nav class="nq-navbawah" aria-label="Navigasi utama HP" data-nq-tur="shell-navbawah">
    @foreach ($item as $i)
        @if ($i['jenis'] === 'tautan')
            <a href="{{ $i['url'] }}" wire:navigate @class(['nq-aktif' => $i['aktif']]) @if ($i['aktif']) aria-current="page" @endif>
                {!! \App\Filament\Support\IkonGaris::svg($i['ikon']) !!}
                <span>{{ $i['label'] }}</span>
            </a>
        @else
            <button type="button" x-data x-on:click="{{ $aksi[$i['jenis']] }}" aria-label="{{ $aria[$i['jenis']] }}{{ $i['badge'] ? ' ('.$i['badge'].' belum dibaca)' : '' }}" data-nq-navbawah="{{ $i['jenis'] }}">
                {!! \App\Filament\Support\IkonGaris::svg($i['ikon']) !!}
                <span>{{ $i['label'] }}</span>
                @if ($i['badge'])
                    <span class="nq-navbawah-badge nq-angka" aria-hidden="true">{{ $i['badge'] > 99 ? '99+' : $i['badge'] }}</span>
                @endif
            </button>
        @endif
    @endforeach
</nav>
