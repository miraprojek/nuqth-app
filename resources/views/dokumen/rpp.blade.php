{{-- RPP Kurikulum Merdeka (mapel umum & kejuruan), Tahap 12B D-141. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>RPP — {{ $mapel->nama }} {{ $rencana->kelas->nama }}</title>
@include('dokumen._gaya-akademik')
</head>
<body>
@include('dokumen._kop-akademik')
<h1>RENCANA PELAKSANAAN PEMBELAJARAN (RPP)</h1>
<div class="sub">{{ $rencana->judul }}</div>
@include('dokumen._rencana-identitas')
<h2>Capaian pembelajaran / materi pokok</h2>
<table class="grid">
    @foreach ($rencana->butir as $i => $b)
        <tr><td class="tengah" style="width:8mm">{{ $i + 1 }}</td><td>@include('dokumen._teks-campuran', ['teks' => $b->materi])@if ($b->cabang_ilmu)<div class="kecil">{{ $b->cabang_ilmu }}</div>@endif</td></tr>
    @endforeach
</table>
@foreach ($rencana->jenis->bagian() as $kunci => [$label])
    @if (filled($rencana->isi[$kunci] ?? null))
        <h2>{{ $label }}</h2>
        @include('dokumen._teks-campuran', ['teks' => $rencana->isi[$kunci]])
    @endif
@endforeach
@include('dokumen._rencana-ttd')
</body>
</html>
