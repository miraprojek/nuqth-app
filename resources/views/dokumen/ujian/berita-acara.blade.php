@include('dokumen.ujian._awal')
@forelse ($ruang as $r)
@php
    $rs = $r['rs']; $ba = $rs->berita_acara ?? []; $rk = $ba['rekap'] ?? [];
    $absen = array_values(array_filter($r['peserta'], fn ($p) => in_array($p['kehadiran'], ['izin', 'sakit', 'alpa'], true)));
    $jam = ($ba['mulai_aktual'] ?? $rs->mulai->format('H.i')).'–'.($ba['selesai_aktual'] ?? $rs->selesai->format('H.i'));
@endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $rs->ruang->nama])
    <p class="paragraf">Pada hari {{ $rs->tanggal->translatedFormat('l, d F Y') }}, telah dilaksanakan ujian tulis dengan rincian sebagai berikut.</p>
    <x-pdf.identitas :kiri="[['Mata ujian', $r['jadwal']], ['Ruang', $rs->ruang->nama]]" :kanan="[['Sesi', (string) $rs->sesi_ke], ['Waktu pelaksanaan', $jam]]" />
    <div class="bar">KEHADIRAN PESERTA</div>
    <x-pdf.tabel :kolom="[['Terdaftar', null, 'n'], ['Hadir', null, 'n'], ['Terlambat', null, 'n'], ['Izin', null, 'n'], ['Sakit', null, 'n'], ['Alpa', null, 'n']]"
        :baris="[[count($r['peserta']), ...array_map(fn ($k) => $rk[$k] ?? 0, ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'])]]" />
    @if ($absen)
        <div class="bar">PESERTA TIDAK HADIR</div>
        <x-pdf.tabel :kolom="[['No', 9, 'n'], ['No. peserta', 36, 'kode'], ['Nama', null], ['Rombel', 28], ['Keterangan', 26, 'n']]"
            :baris="array_map(fn ($p, $i) => [$i + 1, $p['no'], $p['nama'], $p['kelas'], ucfirst($p['kehadiran'])], $absen, array_keys($absen))" />
    @endif
    <div class="utuh">
        <div class="bar">CATATAN PELAKSANAAN</div>
        <div class="kotak-isi" style="min-height: 22mm">{{ $ba['catatan'] ?? '–' }}</div>
        <p class="paragraf">Demikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>
        <x-pdf.ttd :kolom="[null, ['atas' => $kop['kota'].', '.$rs->tanggal->translatedFormat('d F Y'), 'jabatan' => 'Pengawas,', 'nama' => $r['pengawas'], 'gambar' => $r['ttd']]]" />
        <p class="kecil">Difinalkan {{ $rs->ba_final_pada?->translatedFormat('d F Y H.i') }}</p>
    </div>
</div>
@empty
@include('dokumen.ujian._kosong', ['pesan' => 'Belum ada berita acara yang difinalkan.'])
@endforelse
@include('dokumen.ujian._akhir')
