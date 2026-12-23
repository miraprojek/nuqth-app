{{-- Laporan EQ / SQ (Tahap 12E-2), maksimal 2 halaman. Tanpa peringkat atau pembanding kelas (§B2). QR EQ. / SQ. di kaki lembar. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Dokumen\NomorPegawai;
    use App\Support\Format\AngkaId;
    use App\Support\Grafik\GrafikSvg as G;
    $s = $h->santri; $N = $h->narasi['paragraf'] ?? []; $sq = $h->jenis_analisis === 'SQ';
    $judul = $sq ? 'KECERDASAN SPIRITUAL (SQ)' : 'KECERDASAN EMOSIONAL (EQ)';
@endphp
@section('judul-berkas', $sq ? 'Laporan Kecerdasan Spiritual' : 'Laporan Kecerdasan Emosional')
@section('kelas-body', 'padat')
@section('gaya')
<style>
    table.identitas td.v { width: auto; }
    table.identitas td.f { width: 30mm; padding: 1mm 0 0; }
    .narasi { text-align: justify; line-height: 1.35; margin: 0 0 1.2mm; }
    table.nilai td.isi { line-height: 1.25; vertical-align: top; }
</style>
@endsection
@section('isi')
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
    <div class="judul">LAPORAN {{ $judul }}</div>
    <div class="subjudul">{{ $h->sesi->nama }} · Tahun Pelajaran {{ $h->sesi->tahunAjaran->nama }} · Semester {{ $h->sesi->semester->getLabel() }}</div>
    @php($id = [['Nama', $s->nama], ['NIS', $s->nis], ['Kelas', $h->kelas?->nama], ['Jenis kelamin', $s->jk->getLabel()], ['Tanggal isi', $h->dihitung_at->translatedFormat('j F Y')], ['Gambaran umum', AngkaId::persen($h->skor_total).' · '.$total]])
    <table class="identitas">
        @foreach ($id as $i => $r)
            <tr><td class="l">{{ $r[0] }}</td><td class="t">:</td><td class="v">{{ $r[1] ?: '–' }}</td>@if ($i === 0)<td class="f" rowspan="{{ count($id) }}"><x-pdf.pas-foto :src="$foto" /></td>@endif</tr>
        @endforeach
    </table>

    <div class="bar">Gambaran per bidang</div>
    <div style="text-align: center"><img src="{{ G::dataUri(G::batang(array_map(fn ($b) => ['label' => $b['nama'], 'nilai' => $b['persen']], $baris), 520, 0)) }}" alt="" style="width: 150mm"></div>
    <table class="nilai">
        <thead><tr><th style="width: 36mm">Bidang</th><th style="width: 17mm">Persen</th><th style="width: 32mm">Gambaran</th><th>Yang diamati</th></tr></thead>
        @foreach ($baris as $i => $b)
            <tr @if ($i % 2) class="zebra" @endif><td>{{ $b['nama'] }}</td><td class="n">{{ AngkaId::persen($b['persen']) }}</td><td class="n">{{ $b['band'] }}</td><td class="isi">{{ $deskripsi[$b['kode']]['pengertian'] ?? '' }}</td></tr>
        @endforeach
    </table>

    <div class="bar">Ringkasan</div>
    @foreach (['ringkasan', 'kekuatan', 'pengembangan', 'kualitas'] as $k)@isset($N[$k])<p class="narasi">{{ $N[$k] }}</p>@endisset @endforeach

    <div class="utuh">
        <div class="bar">Saran pendampingan</div>
        @foreach (['ortu', 'guru', 'penutup'] as $k)@isset($N[$k])<p class="narasi">{{ $N[$k] }}</p>@endisset @endforeach
        <div class="kecil">{{ $h->narasi['disclaimer'] ?? $h->instrumen->disclaimer }}</div>
        <x-pdf.ttd :qr="$qr" :kolom="[
            ['jabatan' => istilah('wali'), 'nama' => null],
            ['jabatan' => 'Wali Kelas', 'nama' => $wali?->nama(), 'nomor' => NomorPegawai::label($wali?->niy)],
            ['atas' => $tanggal, 'jabatan' => $kop['jabatan'], 'nama' => $kop['kepala'], 'nomor' => NomorPegawai::label($kop['nomor'])],
        ]" />
    </div>
@endsection
