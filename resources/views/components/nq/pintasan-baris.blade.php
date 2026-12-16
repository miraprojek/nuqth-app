{{-- Baris ≤ 5 ikon pintasan horizontal (UI v2, pola sub-halaman §15A.5). Target sentuh ≥ 44 px, label teks di bawah ikon.
     :item = list of ['label' => string, 'url' => string, 'ikon' => kunci App\Filament\Support\IkonGaris]. --}}
@props(['item' => [], 'judul' => 'Pintasan'])
@if ($item !== [])
    <nav {{ $attributes->class(['nq-pintasan-baris']) }} aria-label="{{ $judul }}">
        <h3 class="nq-label-kapital">{{ $judul }}</h3>
        <ul>
            @foreach (array_slice($item, 0, 5) as $p)
                <li>
                    <a href="{{ $p['url'] }}" wire:navigate>
                        <span class="nq-pintasan-baris-ikon">{!! \App\Filament\Support\IkonGaris::svg($p['ikon']) !!}</span>
                        <span>{{ $p['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
