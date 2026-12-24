{{-- Lembar A4 3 × 3: halaman ganjil depan, genap belakang (kolom dicerminkan). Cetak bolak-balik "balik sisi panjang", skala 100%. --}}
@php use App\Support\Dokumen\DataKartuSantri as D; $potong = D::garisPotong(); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Kartu {{ istilah('santri') }} (A4)</title>
@include('dokumen.kartu-santri._gaya')
<style>
    .lembar { position: relative; width: 210mm; height: 296mm; page-break-after: always; }
    .lembar.akhir { page-break-after: auto; }
    .kartu, .potong { position: absolute; }
</style>
</head>
<body>
@foreach (array_chunk($kartu, 9) as $lembar)
    @foreach ([false, true] as $belakang)
        <div class="lembar{{ $loop->last && $loop->parent->last ? ' akhir' : '' }}">
            <img class="potong" src="{{ $potong }}" alt="" style="left: 0; top: 0; width: 210mm; height: 297mm">
            @foreach (D::slot($lembar, $belakang) as $slot => $k)
                <div class="kartu" style="left: {{ D::KIRI + ($slot % 3) * (D::LEBAR + D::JARAK) }}mm; top: {{ D::ATAS + intdiv($slot, 3) * (D::TINGGI + D::JARAK) }}mm">
                    @include('dokumen.kartu-santri.'.($belakang ? '_belakang' : '_depan'), ['luber' => 1])
                </div>
            @endforeach
        </div>
    @endforeach
@endforeach
</body>
</html>
