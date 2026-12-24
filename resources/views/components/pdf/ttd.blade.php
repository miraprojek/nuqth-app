{{--
    Blok tanda tangan + strip QR (opsional) yang tidak boleh terpotong halaman. $kolom: list {atas?, jabatan, nama?, nomor?, gambar? (data URI tanda tangan)};
    teks Arab dikirim sebagai HtmlString dari ArabPdf. Kolom null = pengisi ruang. Slot = sel pertama (mis. pas foto). Baris terpisah supaya garis nama sejajar.
--}}
@props(['kolom', 'qr' => null, 'bahasa' => 'id'])
@php
    $foto = $slot->isNotEmpty();
    // Kolom bertanggal pada susunan tiga kolom dilebarkan agar tempat-tanggal Masehi + Hijriah tetap satu baris.
    $tiga = count($kolom) === 3 && ! $foto;
    $tanggal = $bahasa === 'ar' ? 0 : 2;
    $lebar = fn (int $i): float => $tiga ? ($i === $tanggal ? 42 : 29) : 100 / (count($kolom) + ($foto ? 1 : 0));
    $kelas = $bahasa === 'ar' ? 'ar-kecil' : '';
@endphp
<div class="utuh">
    <table class="ttd-rp">
        <tr>
            @if ($foto) <td rowspan="5" style="width: {{ $lebar(0) }}%">{{ $slot }}</td> @endif
            @foreach ($kolom as $i => $k) <td class="{{ $kelas }} bawah{{ $tiga && $bahasa !== 'ar' ? ' tanggal' : '' }}" style="width: {{ $lebar($i) }}%">{{ $k['atas'] ?? '' }}&nbsp;</td> @endforeach
        </tr>
        <tr>@foreach ($kolom as $k) <td class="{{ $kelas }}">{{ $k['jabatan'] ?? '' }}</td> @endforeach</tr>
        <tr>@foreach ($kolom as $k) <td class="ruang">@if ($k['gambar'] ?? null)<img src="{{ $k['gambar'] }}" style="height: 12mm" alt="">@endif</td> @endforeach</tr>
        <tr>@foreach ($kolom as $k) <td class="tebal-garis latin" dir="ltr">{{ $k === null ? '' : (($k['nama'] ?? null) ?: '...................................') }}</td> @endforeach</tr>
        <tr>@foreach ($kolom as $k) <td class="latin nomor" dir="ltr">{{ $k['nomor'] ?? '' }}&nbsp;</td> @endforeach</tr>
    </table>
    @if ($qr)
        <x-pdf.qr-verifikasi :kode="$qr['kode']" :url="$qr['url']" :bahasa="$bahasa" />
    @endif
</div>
