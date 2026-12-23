{{-- Laporan Individu Kecerdasan Majemuk (Tahap 12E-1), maksimal 3 halaman per santri; beberapa lembar = cetak massal. QR KM. di kaki lembar. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Dokumen\NomorPegawai;
    use App\Support\Format\AngkaId;
    use App\Support\Grafik\GrafikSvg as G;
    $SUMBER = ['SANTRI' => 'Diri sendiri', 'WALI_SANTRI' => istilah('wali'), 'GURU' => istilah('ustadz')];
@endphp
@section('judul-berkas', 'Laporan Kecerdasan Majemuk')
@section('kelas-body', 'padat')
@section('gaya')
<style>
    table.identitas td.v { width: auto; }
    table.identitas td.f { width: 30mm; padding: 1mm 0 0; }
    .narasi { text-align: justify; line-height: 1.35; margin: 0 0 1.2mm; }
    table.nilai td.bintang { color: #0B5D4B; font-weight: bold; }
    table.nilai td.isi { line-height: 1.2; vertical-align: top; }
    .baru { page-break-before: always; }
</style>
@endsection
@section('isi')
@foreach ($lembar as $l)
    @php
        $h = $l['h']; $s = $h->santri; $kop = $l['kop']; $N = $h->narasi['paragraf'] ?? []; $D = array_column($l['banding'], 'nama', 'kode');
        $adaRata = collect($l['banding'])->contains(fn ($b) => $b['rata'] !== null) && $h->sesi->hasil()->where('kelas_id', $h->kelas_id)->count() > 1;
        $seri = [['nama' => 'Ananda', 'nilai' => array_column($l['banding'], 'persen')]];
        if ($adaRata) { $seri[] = ['nama' => 'Rata-rata kelas', 'nilai' => array_column($l['banding'], 'rata')]; }
    @endphp
    <div @if (! $loop->first) class="baru" @endif>
        <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
        <div class="judul">LAPORAN ANALISIS KECERDASAN MAJEMUK</div>
        <div class="subjudul">{{ $h->sesi->nama }} · Tahun Pelajaran {{ $h->sesi->tahunAjaran->nama }} · Semester {{ $h->sesi->semester->getLabel() }}</div>
        @php($id = [['Nama', $s->nama], ['NIS', $s->nis], ['Kelas', $h->kelas?->nama], ['Jenis kelamin', $s->jk->getLabel()], ['Tanggal tes', $h->dihitung_at->translatedFormat('j F Y')], ['Profil', $h->label_profil], ['Menonjol', collect($h->dominan)->map(fn ($k) => $D[$k] ?? $k)->implode(', ')], ['Gaya belajar', $h->gaya_belajar]])
        <table class="identitas">
            @foreach ($id as $i => $r)
                <tr><td class="l">{{ $r[0] }}</td><td class="t">:</td><td class="v">{{ $r[1] ?: '–' }}</td>@if ($i === 0)<td class="f" rowspan="{{ count($id) }}"><x-pdf.pas-foto :src="$l['foto']" /></td>@endif</tr>
            @endforeach
        </table>

        <div class="bar">Profil delapan kecerdasan</div>
        <table class="dua"><tr>
            <td style="text-align: center"><img src="{{ G::dataUri(G::radar(array_values($D), $seri, 270)) }}" alt="" style="width: 84mm"></td>
            <td style="text-align: center; padding-top: 6mm"><img src="{{ G::dataUri(G::batang(array_map(fn ($b) => ['label' => $b['nama'], 'nilai' => $b['persen']], $l['banding']), 400, 0)) }}" alt="" style="width: 88mm"></td>
        </tr></table>
        <table class="nilai">
            <thead><tr><th>Kecerdasan</th><th style="width: 16mm">Skor</th><th style="width: 18mm">Persen</th><th style="width: 27mm">Kategori</th><th style="width: 22mm">Rata kelas</th><th style="width: 22mm">Persentil</th><th style="width: 28mm">Keterangan</th></tr></thead>
            @foreach ($l['banding'] as $i => $b)
                <tr @if ($i % 2) class="zebra" @endif>
                    <td>{{ $b['nama'] }}</td><td class="n">{{ $b['skor'] }}/{{ $b['maks'] }}</td><td class="n">{{ AngkaId::persen($b['persen']) }}</td><td class="n">{{ $b['band'] }}</td>
                    <td class="n">{{ $adaRata ? AngkaId::persen($b['rata']) : '–' }}</td><td class="n">{{ $adaRata ? AngkaId::nilai($b['persentil'], 0) : '–' }}</td>
                    <td class="n bintang">{{ $b['dominan'] ? ($h->dasar_dominan === 'AMBANG' ? '✓ Menonjol' : '✓ Relatif tertinggi') : '' }}</td>
                </tr>
            @endforeach
        </table>
        <div class="kecil">Persentil menunjukkan posisi di antara teman sekelas yang sudah mengisi, bukan nilai prestasi.</div>

        <div class="bar">Ringkasan profil</div>
        @foreach (['ringkasan', 'intensitas', 'kombinasi'] as $k)@isset($N[$k])<p class="narasi">{{ $N[$k] }}</p>@endisset @endforeach

        <div class="bar">Pengembangan dan gaya belajar</div>
        @foreach (['posisi', 'pengembangan', 'gaya', 'kualitas'] as $k)@isset($N[$k])<p class="narasi">{{ $N[$k] }}</p>@endisset @endforeach

        @if (count($l['tri']['sumber']) > 1)
            <div class="utuh">
                <div class="bar">Pembanding dari pengamat</div>
                <table class="nilai">
                    <thead><tr><th>Sumber</th>@foreach ($D as $nama)<th style="font-size: 6.8pt">{{ $nama }}</th>@endforeach</tr></thead>
                    @foreach ($l['tri']['sumber'] as $kode => $t)
                        <tr @if ($loop->even) class="zebra" @endif><td>{{ $SUMBER[$kode] }}{{ $t['n'] > 1 ? ' ('.$t['n'].')' : '' }}</td>@foreach ($D as $k => $nama)<td class="n">{{ AngkaId::nilai($t['persen'][$k] ?? null, 0) }}{{ in_array($k, $t['dominan'], true) ? ' ✓' : '' }}</td>@endforeach</tr>
                    @endforeach
                    <tr class="rekap"><td colspan="{{ count($D) + 1 }}">Disepakati minimal dua sumber: {{ $l['tri']['sepakat'] === [] ? 'belum ada' : collect($l['tri']['sepakat'])->map(fn ($k) => $D[$k])->implode(', ') }}</td></tr>
                </table>
            </div>
        @endif

        @if (($h->narasi['rekomendasi'] ?? []) !== [])
            <div class="utuh">
                <div class="bar">Rekomendasi kegiatan dan bidang</div>
                <table class="nilai">
                    <thead><tr><th style="width: 25mm">Kecerdasan</th><th>Media belajar</th><th>Ekstrakurikuler</th><th>Jurusan</th><th>Karier</th></tr></thead>
                    @foreach ($h->narasi['rekomendasi'] as $i => $r)
                        <tr @if ($i % 2) class="zebra" @endif><td class="isi"><strong>{{ $r['nama'] }}</strong></td>@foreach (['belajar', 'ekskul', 'jurusan', 'karier'] as $k)<td class="isi">{{ $r[$k] }}</td>@endforeach</tr>
                    @endforeach
                </table>
            </div>
        @endif

        <div class="utuh">
            <div class="bar">Saran pendampingan</div>
            @foreach (['ortu', 'guru', 'penutup'] as $k)@isset($N[$k])<p class="narasi">{{ $N[$k] }}</p>@endisset @endforeach
            <div class="kecil">{{ $h->narasi['disclaimer'] ?? $h->instrumen->disclaimer }}</div>
            <x-pdf.ttd :qr="$l['qr']" :kolom="[
                ['jabatan' => istilah('wali'), 'nama' => null],
                ['jabatan' => 'Wali Kelas', 'nama' => $l['wali']?->nama(), 'nomor' => NomorPegawai::label($l['wali']?->niy)],
                ['atas' => $l['tanggal'], 'jabatan' => $kop['jabatan'], 'nama' => $kop['kepala'], 'nomor' => NomorPegawai::label($kop['nomor'])],
            ]" />
        </div>
    </div>
@endforeach
@endsection
