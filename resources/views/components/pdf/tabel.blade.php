{{--
    Tabel resmi yang boleh lebih dari satu halaman (D-232): kepala berulang, zebra, dan tiga baris terakhir disatukan dengan total + slot
    (tanda tangan/catatan) supaya tidak ada halaman yatim. $kolom: list [judul, lebar mm|null, kelas?]; $baris: list sel, atau string = baris kelompok. $penuh = lebar tabel dalam mm (lanskap 271).
--}}
@props(['kolom', 'baris', 'total' => null, 'tinggi' => null, 'penuh' => 184, 'kosong' => 'Belum ada data.'])
@php
    $baris = array_values($baris);
    // Tanpa total dan slot tidak ada yang perlu disatukan: satu tabel utuh supaya kepala selalu berulang.
    $ikat = $total !== null || trim((string) $slot) !== '';
    $potong = $ikat ? max(0, count($baris) - 3) : 0;
    // Baris kelompok tidak boleh tertinggal sendirian di akhir bagian pertama.
    while ($potong > 0 && is_string($baris[$potong - 1])) {
        $potong--;
    }
    // DomPDF hanya menghormati lebar persen pada table-layout: fixed; kolom tanpa lebar berbagi sisa.
    $tetap = array_sum(array_map(fn (array $k) => $k[1] ?? 0, $kolom));
    $bebas = count(array_filter($kolom, fn (array $k): bool => ($k[1] ?? null) === null));
    $lebar = fn (array $k): string => 'width: '.round(100 * ($k[1] ?? ($penuh - $tetap) / $bebas) / $penuh, 3).'%';
    $urut = 0;
@endphp
@foreach (array_filter([array_slice($baris, 0, $potong), array_slice($baris, $potong)], fn ($b, $i) => $i === 1 || $b !== [], ARRAY_FILTER_USE_BOTH) as $bagian => $isi)
@if ($bagian === 1 && $ikat)<div class="utuh">@endif
<table class="nilai tetap{{ $bagian === 1 && $potong > 0 ? ' lanjut' : '' }}">
    @if ($bagian === 0 || $potong === 0)
        <thead><tr>@foreach ($kolom as $k)<th style="{{ $lebar($k) }}">{{ $k[0] }}</th>@endforeach</tr></thead>
    @endif
    <tbody>
        @if ($bagian === 1 && $potong > 0)<tr class="ukur">@foreach ($kolom as $k)<td style="{{ $lebar($k) }}"></td>@endforeach</tr>@endif
        @foreach ($isi as $b)
            @if (is_string($b))
                @php $urut = 0; @endphp
                <tr class="grup"><td colspan="{{ count($kolom) }}">{{ $b }}</td></tr>
            @else
                <tr class="{{ $urut++ % 2 ? 'zebra' : '' }}">@foreach (array_values($b) as $i => $sel)<td class="{{ $kolom[$i][2] ?? '' }}"@if ($tinggi) style="height: {{ $tinggi }}mm"@endif>{{ $sel }}</td>@endforeach</tr>
            @endif
        @endforeach
        @if ($baris === [])<tr><td colspan="{{ count($kolom) }}" class="n">{{ $kosong }}</td></tr>@endif
        @if ($total && $bagian === 1)<tr class="rekap"><td colspan="{{ count($kolom) - 1 }}" class="u">{{ $total[0] }}</td><td class="u">{{ $total[1] }}</td></tr>@endif
    </tbody>
</table>
@if ($bagian === 1 && $ikat){{ $slot }}</div>@endif
@endforeach
