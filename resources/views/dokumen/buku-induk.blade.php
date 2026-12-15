<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Buku Induk — {{ $santri->nama }}</title>
@include('dokumen._gaya')
<style>
    .foto { width: 30mm; height: 40mm; border: 1px solid #94a3b8; text-align: center; float: right; margin: 0 0 3mm 4mm; }
    .foto img { width: 30mm; height: 40mm; }
    .foto span { display: block; padding-top: 17mm; font-size: 8pt; color: #64748b; }
</style>
</head>
<body>
@include('dokumen._kop')

<h1>BUKU INDUK {{ mb_strtoupper(istilah('santri')) }}</h1>
<p class="tengah kecil">Dicetak {{ now()->translatedFormat('j F Y H.i') }}</p>

<div class="foto">
    @if ($foto)
        <img src="{{ $foto }}" alt="">
    @else
        <span>FOTO 3 × 4</span>
    @endif
</div>

<h2>A. Identitas</h2>
<table class="data">
    <tr><td class="l">Nama lengkap</td><td>{{ $santri->nama }}</td></tr>
    <tr><td class="l">Nama panggilan</td><td>{{ $santri->nama_panggilan ?? '—' }}</td></tr>
    <tr><td class="l">NIS / NISN</td><td>{{ $santri->nis }} / {{ $santri->nisn ?? '—' }}</td></tr>
    <tr><td class="l">NIK</td><td>{{ $santri->nikSamar() ?? '—' }}</td></tr>
    <tr><td class="l">Jenis kelamin</td><td>{{ $santri->jk->getLabel() }}</td></tr>
    <tr><td class="l">Tempat, tanggal lahir</td><td>{{ $santri->tempat_lahir ?? '—' }}, {{ $santri->tanggal_lahir?->translatedFormat('j F Y') ?? '—' }}</td></tr>
    <tr><td class="l">Anak ke-</td><td>{{ $santri->anak_ke ?? '—' }}</td></tr>
    <tr><td class="l">Asal sekolah</td><td>{{ $santri->asal_sekolah ?? '—' }}</td></tr>
    <tr><td class="l">Unit / kelas</td><td>{{ $santri->unit->nama }} / {{ $santri->kelas?->nama ?? '—' }}</td></tr>
    <tr><td class="l">Status</td><td>{{ $santri->status->getLabel() }}</td></tr>
    <tr><td class="l">Tanggal masuk</td><td>{{ $santri->tanggal_masuk?->translatedFormat('j F Y') ?? '—' }}</td></tr>
    @if ($santri->tanggal_keluar)
        <tr><td class="l">Tanggal keluar</td><td>{{ $santri->tanggal_keluar->translatedFormat('j F Y') }}</td></tr>
    @endif
</table>

<h2>B. Alamat</h2>
<table class="data">
    <tr><td class="l">Alamat</td><td>{{ $santri->alamat ?? '—' }}</td></tr>
    <tr><td class="l">Desa / kecamatan</td><td>{{ $santri->desa ?? '—' }} / {{ $santri->kecamatan ?? '—' }}</td></tr>
    <tr><td class="l">Kabupaten / provinsi</td><td>{{ $santri->kabupaten ?? '—' }} / {{ $santri->provinsi ?? '—' }} {{ $santri->kode_pos }}</td></tr>
</table>

<h2>C. {{ istilah('wali') }}</h2>
@if ($santri->wali->isEmpty())
    <p class="kecil">Belum ada data.</p>
@else
    <table class="grid">
        <tr><th>Nama</th><th>Hubungan</th><th>HP</th><th>Pekerjaan</th><th>Pendidikan</th></tr>
        @foreach ($santri->wali as $w)
            <tr>
                <td>{{ $w->nama }}@if ($w->pivot->is_utama) <span class="kecil">(utama)</span>@endif</td>
                <td>{{ \App\Enums\HubunganWali::tryFrom((string) $w->pivot->hubungan)?->getLabel() ?? $w->pivot->hubungan }}</td>
                <td>{{ $w->phone ?? '—' }}</td>
                <td>{{ $w->pekerjaan ?? '—' }}</td>
                <td>{{ $w->pendidikan ?? '—' }}</td>
            </tr>
        @endforeach
    </table>
@endif

<h2>D. Riwayat Kelas</h2>
@if ($santri->riwayatKelas->isEmpty())
    <p class="kecil">Belum ada riwayat kelas.</p>
@else
    <table class="grid">
        <tr><th>Tahun ajaran</th><th>Kelas</th><th>Mulai</th><th>Selesai</th><th>Status</th></tr>
        @foreach ($santri->riwayatKelas as $r)
            <tr>
                <td>{{ $r->kelas?->tahunAjaran?->nama ?? '—' }}</td>
                <td>{{ $r->kelas?->nama ?? '—' }}</td>
                <td>{{ $r->mulai->translatedFormat('j M Y') }}</td>
                <td>{{ $r->selesai?->translatedFormat('j M Y') ?? '—' }}</td>
                <td>{{ $r->status->getLabel() }}</td>
            </tr>
        @endforeach
    </table>
@endif

<h2>E. Mutasi</h2>
@if ($santri->mutasi->isEmpty())
    <p class="kecil">Tidak ada mutasi.</p>
@else
    <table class="grid">
        <tr><th>Tanggal</th><th>Jenis</th><th>Nomor surat</th><th>Keterangan</th></tr>
        @foreach ($santri->mutasi as $m)
            <tr>
                <td>{{ $m->tanggal->translatedFormat('j M Y') }}</td>
                <td>{{ $m->jenis->getLabel() }}</td>
                <td>{{ $m->nomor_surat }}</td>
                <td>{{ $m->alasan }}</td>
            </tr>
        @endforeach
    </table>
@endif

<h2>F. Nilai &amp; Rapor</h2>
<p class="kecil">Rekap nilai per semester ditambahkan setelah modul penilaian tersedia.</p>

<div class="ttd">
    {{ $pondok['kota'] !== '' ? $pondok['kota'].', ' : '' }}{{ now()->translatedFormat('j F Y') }}<br>
    {{ istilah('mudir') }}
    <div class="ruang"></div>
    ( ................................ )
</div>
</body>
</html>
