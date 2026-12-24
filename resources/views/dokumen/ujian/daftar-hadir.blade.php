@include('dokumen.ujian._awal')
@forelse ($ruang as $r)
@php
    $rs = $r['rs'];
    $sah = array_map(fn ($p, $i) => ['atas' => $i === count($r['daftarPengawas']) - 1 ? $kop['kota'].', '.$rs->tanggal->translatedFormat('d F Y') : '', 'jabatan' => 'Pengawas'.(count($r['daftarPengawas']) > 1 ? ' '.($i + 1) : '').',', ...$p], $r['daftarPengawas'], array_keys($r['daftarPengawas']));
    // Kolom paraf berselang-seling kiri dan kanan supaya tanda tangan tidak bertumpuk.
    $paraf = fn (int $n) => new \Illuminate\Support\HtmlString('<div style="padding-left: '.($n % 2 ? 0 : 20).'mm">'.$n.'.</div>');
@endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $rs->ruang->nama])
    <x-pdf.identitas :kiri="[['Mata ujian', $r['jadwal']], ['Hari, tanggal', $rs->tanggal->translatedFormat('l, d F Y')]]" :kanan="[['Sesi', $rs->sesi_ke.' · '.$rs->mulai->format('H.i').'–'.$rs->selesai->format('H.i')], ['Jumlah peserta', (string) count($r['peserta'])]]" />
    <x-pdf.tabel :kolom="[['Kursi', 12, 'n'], ['No. peserta', 36, 'kode'], ['Nama', null], ['Rombel', 24], ['Tanda tangan', 44]]" :tinggi="6.2"
        :baris="array_map(fn ($p, $i) => [$p['kursi'], $p['no'], $p['nama'], $p['kelas'], $paraf($i + 1)], $r['peserta'], array_keys($r['peserta']))">
        <p class="kecil" style="margin: 1.5mm 0 0">Hadir: ............ peserta · Tidak hadir: ............ peserta</p>
        <x-pdf.ttd :kolom="count($sah) > 1 ? $sah : [null, $sah[0] ?? ['atas' => $kop['kota'].', '.$rs->tanggal->translatedFormat('d F Y'), 'jabatan' => 'Pengawas,']]" />
    </x-pdf.tabel>
</div>
@empty
@include('dokumen.ujian._kosong')
@endforelse
@include('dokumen.ujian._akhir')
