{{-- Slip gaji, setengah A4 lanskap (docs/STANDAR-PDF.md). Pendapatan dan potongan berdampingan dalam satu tabel supaya bisa menyambung ke halaman berikutnya. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Accounting\Rupiah;
    use App\Support\Dokumen\NomorPegawai;
    use Illuminate\Support\HtmlString;
    $masuk = $s->item->where('jenis', 'pendapatan')->sortBy('urutan')->values()
        ->map(fn ($i): array => [$i->nama.($i->qty > 1 ? ' ('.$i->qty.' × '.Rupiah::format($i->tarif).')' : ''), Rupiah::format($i->jumlah)])->all();
    $keluar = $s->item->where('jenis', 'potongan')->sortBy('urutan')->values()->map(fn ($i): array => [$i->nama, Rupiah::format($i->jumlah)])->all() ?: [['Tidak ada potongan', '']];
    $baris = array_map(fn (int $i): array => [...($masuk[$i] ?? ['', '']), ...($keluar[$i] ?? ['', ''])], range(0, max(count($masuk), count($keluar)) - 1));
    $baris[] = array_map(fn (string $t): HtmlString => new HtmlString('<strong>'.e($t).'</strong>'), ['Total pendapatan', Rupiah::format($s->bruto), 'Total potongan', Rupiah::format($s->potongan)]);
@endphp
@section('judul-berkas', 'Slip Gaji '.$s->nomor)
@section('kelas-body', 'padat')
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">SLIP GAJI</div>
    <div class="subjudul">Nomor {{ $s->nomor }} · {{ \Illuminate\Support\Carbon::create($s->periode->tahun, $s->periode->bulan, 1)->translatedFormat('F Y') }}</div>
    <x-pdf.identitas :kiri="[['Nama', $s->pegawai?->nama()], ['Nomor pegawai', NomorPegawai::label($s->pegawai?->niy)]]" :kanan="[['Unit', $s->pegawai?->unit?->nama], ['Mengajar / hadir', $s->jam_mengajar.' jam / '.$s->hari_hadir.' hari']]" />
    <x-pdf.tabel :kolom="[['Pendapatan', null], ['Jumlah', 30, 'u'], ['Potongan', null], ['Jumlah', 30, 'u']]" :baris="$baris" :total="['Gaji bersih diterima', Rupiah::format($s->neto)]">
        <div class="terbilang">Terbilang: {{ $terbilang }}</div>
        <x-pdf.ttd :kolom="[['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').now()->translatedFormat('j F Y'), 'jabatan' => 'Bendahara,']]"><div class="kecil ket-ttd">Slip dibuat oleh sistem NUQTH APP. Bersifat rahasia.</div></x-pdf.ttd>
    </x-pdf.tabel>
@endsection
