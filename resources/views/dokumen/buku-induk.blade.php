{{-- Buku induk santri (docs/STANDAR-PDF.md). NIK selalu tersamar. --}}
@extends('dokumen._layout-dokumen')
@php $tgl = fn ($t, string $pola = 'j F Y'): string => $t?->translatedFormat($pola) ?? '–'; @endphp
@section('judul-berkas', 'Buku Induk '.$santri->nama)
@section('gaya') <style>table.data td.l { width: 42mm; } .bar { page-break-after: avoid; } table.belah { width: 100%; border-collapse: collapse; } table.belah > tbody > tr > td, table.belah > tr > td { vertical-align: top; padding: 0; }</style> @endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">BUKU INDUK {{ mb_strtoupper(istilah('santri')) }}</div>
    <div class="subjudul">Dicetak {{ now()->translatedFormat('j F Y H.i') }}</div>

    <div class="bar">A. Identitas</div>
    <table class="belah"><tr>
        <td>@include('dokumen._data', ['baris' => [
            ['Nama lengkap', $santri->nama],
            ['Nama panggilan', $santri->nama_panggilan ?? '–'],
            ['NIS / NISN', $santri->nis.' / '.($santri->nisn ?? '–')],
            ['NIK', $santri->nikSamar() ?? '–'],
            ['Jenis kelamin', $santri->jk->getLabel()],
            ['Tempat, tanggal lahir', ($santri->tempat_lahir ?? '–').', '.$tgl($santri->tanggal_lahir)],
            ['Anak ke-', $santri->anak_ke ?? '–'],
            ['Asal sekolah', $santri->asal_sekolah ?? '–'],
            ['Unit / kelas', $santri->unit->nama.' / '.($santri->kelas->nama ?? '–')],
            ['Status', $santri->status->getLabel()],
            ['Tanggal masuk', $tgl($santri->tanggal_masuk)],
            $santri->tanggal_keluar ? ['Tanggal keluar', $tgl($santri->tanggal_keluar)] : null,
        ]])</td>
        <td style="width: 30mm"><x-pdf.pas-foto :src="$foto" /></td>
    </tr></table>

    <div class="bar">B. Alamat</div>
    @include('dokumen._data', ['baris' => [
        ['Alamat', $santri->alamat ?? '–'],
        ['Desa / kecamatan', ($santri->desa ?? '–').' / '.($santri->kecamatan ?? '–')],
        ['Kabupaten / provinsi', trim(($santri->kabupaten ?? '–').' / '.($santri->provinsi ?? '–').' '.$santri->kode_pos)],
    ]])

    <div class="bar">C. {{ istilah('wali') }}</div>
    <x-pdf.tabel :kolom="[['Nama', null], ['Hubungan', 28], ['HP', 34], ['Pekerjaan', 34], ['Pendidikan', 26]]" :baris="$santri->wali->map(fn ($w): array => [
        $w->nama.($w->pivot->is_utama ? ' (utama)' : ''), \App\Enums\HubunganWali::tryFrom((string) $w->pivot->hubungan)?->getLabel() ?? $w->pivot->hubungan, $w->phone ?? '–', $w->pekerjaan ?? '–', $w->pendidikan ?? '–',
    ])->all()" />

    <div class="bar">D. Riwayat Kelas</div>
    <x-pdf.tabel kosong="Belum ada riwayat kelas." :kolom="[['Tahun ajaran', null], ['Kelas', 40], ['Mulai', 32, 'n'], ['Selesai', 32, 'n'], ['Status', 30]]" :baris="$santri->riwayatKelas->map(fn ($r): array => [
        $r->kelas?->tahunAjaran?->nama ?? '–', $r->kelas?->nama ?? '–', $tgl($r->mulai, 'j M Y'), $tgl($r->selesai, 'j M Y'), $r->status->getLabel(),
    ])->all()" />

    {{-- Mutasi pendek menempel pada tanda tangan supaya halaman terakhir tidak hanya berisi tanda tangan. --}}
    <div class="{{ $santri->mutasi->count() <= 8 ? 'utuh' : '' }}">
    <div class="bar">E. Mutasi</div>
    <x-pdf.tabel kosong="Tidak ada mutasi." :kolom="[['Tanggal', 28, 'n'], ['Jenis', 36], ['Nomor surat', 44], ['Keterangan', null]]" :baris="$santri->mutasi->map(fn ($m): array => [
        $tgl($m->tanggal, 'j M Y'), $m->jenis->getLabel(), $m->nomor_surat, $m->alasan,
    ])->all()" />

    <div class="utuh">
        <div class="bar">F. Nilai &amp; Rapor</div>
        <div class="kecil">Rekap nilai per semester ditambahkan setelah modul penilaian tersedia.</div>
        <x-pdf.ttd :kolom="[null, ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').now()->translatedFormat('j F Y'), 'jabatan' => istilah('mudir').',']]" />
    </div>
    </div>
@endsection
