{{-- Rapor format nasional, satu santri per halaman (docs/STANDAR-PDF.md). Isi dari snapshot rapor. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Enums\KelompokMapel;
    use App\Enums\Semester;
    use App\Support\Format\AngkaId;
@endphp
@section('judul-berkas', 'Rapor')
@section('isi')
@foreach ($rapor as $r)
    @php($d = $r['data'])
    <div class="halaman {{ count($d['mapel']) + count($d['umum'] ?? []) > 11 ? 'padat' : '' }}">
        @if ($r['draf'])<div class="draf">DRAF</div>@endif
        @include('dokumen._kop-resmi', ['kop' => [...$kop, 'lembaga' => $d['unit']['nama'] ?? $kop['lembaga']]])
        <div class="judul">{{ $pengaturan->judul ?: 'LAPORAN HASIL BELAJAR' }}</div>
        <div class="subjudul">Tahun Ajaran {{ $d['tahun_ajaran'] }} · Semester {{ Semester::from((int) $d['semester'])->getLabel() }}</div>
        <x-pdf.identitas :kiri="[['Nama '.istilah('santri'), $d['santri']['nama']], ['NIS / NISN', $d['santri']['nis'].' / '.($d['santri']['nisn'] ?: '–')]]" :kanan="[['Kelas', $d['kelas']['nama']], ['Nomor rapor', $r['nomor']]]" />

        <div class="bar">A. Nilai Akademik</div>
        <table class="nilai">
            <thead><tr><th style="width: 8mm">No</th><th style="width: 46mm">Mata Pelajaran</th><th style="width: 11mm">KKM</th><th style="width: 12mm">Nilai</th><th style="width: 15mm">Predikat</th><th style="width: 19mm">Ketuntasan</th><th>Capaian</th></tr></thead>
            <tbody>
            @php($kelompok = null)
            @foreach ($d['mapel'] as $i => $m)
                @if ($m['kelompok'] !== $kelompok)
                    @php($kelompok = $m['kelompok'])
                    <tr class="grup"><td colspan="7">{{ KelompokMapel::from($kelompok)->getLabel() }}</td></tr>
                @endif
                <tr class="{{ $i % 2 ? 'zebra' : '' }}">
                    <td class="n">{{ $i + 1 }}</td>
                    <td>{{ $m['nama'] }}</td>
                    <td class="n">{{ $m['kkm'] }}</td>
                    <td class="n"><strong>{{ AngkaId::nilai($m['nilai'] === null ? null : (float) $m['nilai'], 0) }}</strong></td>
                    <td class="n">{{ $m['predikat'] ?? '–' }}</td>
                    <td class="n">@if ($m['tuntas'] === true)<span class="tuntas">✓ Tuntas</span>@elseif ($m['tuntas'] === false)<span class="merah">✗ Belum</span>@else – @endif</td>
                    <td class="kecil">{{ $m['deskripsi'] ?: ($m['predikat_label'] ?? '') }}</td>
                </tr>
            @endforeach
            <tr class="rekap">
                <td colspan="3" class="u">Jumlah / Rata-rata</td>
                <td class="n">{{ AngkaId::nilai((float) $d['jumlah'], 0) }}</td>
                <td colspan="3">{{ AngkaId::nilai($d['rata'] === null ? null : (float) $d['rata']) }}@if ($pengaturan->tampilkan_peringkat && $d['peringkat']) · Peringkat {{ $d['peringkat'] }} dari {{ $d['jumlah_santri'] }}@endif</td>
            </tr>
            </tbody>
        </table>
        @include('dokumen._rapor-umum')

        <div class="utuh">
            <table class="dua"><tr>
                <td><table class="kotak">
                    <tr><th colspan="2">B. Sikap</th></tr>
                    <tr><td style="width: 30mm" class="n">{{ $r['predikat_sikap']?->getLabel() ?? '–' }}</td><td>{{ $r['sikap'] ?: '–' }}</td></tr>
                </table></td>
                <td><table class="kotak">
                    <tr><th colspan="2">C. Ketidakhadiran</th></tr>
                    @foreach (['sakit' => 'Sakit', 'izin' => 'Izin', 'alpa' => 'Tanpa keterangan'] as $kunci => $label)<tr><td>{{ $label }}</td><td class="n" style="width: 24mm">{{ $d['kehadiran'][$kunci] }} hari</td></tr>@endforeach
                </table></td>
            </tr></table>
            <table class="kotak" style="margin-top: 2mm"><tr><th>D. Catatan Wali Kelas</th></tr><tr><td class="tulis">{{ $r['catatan'] ?: '–' }}</td></tr></table>
            <x-pdf.ttd :kolom="[
                ['atas' => 'Mengetahui,', 'jabatan' => 'Orang Tua/Wali,'],
                ['jabatan' => ($pengaturan->jabatan_kepala ?: 'Kepala '.($d['unit']['nama'] ?? 'Sekolah')).',', 'nama' => $d['unit']['kepala'] ?? null],
                ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$tanggal, 'jabatan' => 'Wali Kelas,', 'nama' => $d['wali_kelas'] ?? null],
            ]" />
        </div>
    </div>
@endforeach
@endsection
