{{-- Kartu Santri untuk printer PVC: halaman ganjil depan, genap belakang. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Kartu {{ istilah('santri') }}</title>
@include('dokumen.kartu-santri._gaya')
<style>
    .kartu { position: relative; overflow: hidden; page-break-after: always; }
    .kartu.akhir { page-break-after: auto; }
</style>
</head>
<body>
@foreach ($kartu as $k)
    <div class="kartu">@include('dokumen.kartu-santri._depan', ['luber' => 0])</div>
    <div class="kartu{{ $loop->last ? ' akhir' : '' }}">@include('dokumen.kartu-santri._belakang', ['luber' => 0])</div>
@endforeach
</body>
</html>
