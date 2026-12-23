{{-- Profil Potensi Santri Terpadu (Tahap 12E-2), maksimal 2 halaman, hanya yang disetujui BK. Isi $R/$N sudah disaring menurut pembaca. QR PP. di kaki lembar. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Dokumen\NomorPegawai;
    use App\Support\Format\AngkaId;
    use App\Support\Grafik\GrafikSvg as G;
    use App\Support\Potensi\SusunNarasiTerpadu;
    $s = $p->santri;
    $batang = fn (string $j): array => array_map(fn (string $k): array => ['label' => $nama[$j][$k] ?? $k, 'nilai' => $R[$j]['persen'][$k] ?? 0], array_keys($nama[$j] ?? []));
@endphp
@section('judul-berkas', 'Profil Potensi Santri Terpadu')
@section('kelas-body', 'padat')
@section('gaya')
<style>
    table.identitas td.v { width: auto; }
    table.identitas td.f { width: 30mm; padding: 1mm 0 0; }
    .narasi { text-align: justify; line-height: 1.32; margin: 0 0 1mm; }
    .sub { font-weight: bold; color: #0B5D4B; margin: 0 0 0.6mm; }
    table.nilai td.isi { line-height: 1.25; vertical-align: top; }
    .kotak { border: 0.3mm solid #C9A227; padding: 1.6mm 2.4mm; margin: 1.5mm 0; }
    .kotak .sub { text-align: left; }
</style>
@endsection
@section('isi')
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
    <div class="judul">PROFIL POTENSI {{ mb_strtoupper(istilah('santri')) }} TERPADU</div>
    <div class="subjudul">Tahun Pelajaran {{ $p->tahunAjaran->nama }} · Semester {{ $p->semester->getLabel() }}</div>
    @php($id = [['Nama', $s->nama], ['NIS', $s->nis], ['Kelas', $kelas], ['Jenis kelamin', $s->jk->getLabel()], ['Profil belajar', $R['km']['label_profil'] ?? null], ['Gaya belajar', $R['km']['gaya_belajar'] ?? null], ['Disetujui BK', $p->disetujui_at?->translatedFormat('j F Y')]])
    <table class="identitas">
        @foreach ($id as $i => $r)
            <tr><td class="l">{{ $r[0] }}</td><td class="t">:</td><td class="v">{{ $r[1] ?: '–' }}</td>@if ($i === 0)<td class="f" rowspan="{{ count($id) }}"><x-pdf.pas-foto :src="$foto" /></td>@endif</tr>
        @endforeach
    </table>

    <div class="bar">Gambaran potensi</div>
    <table class="dua"><tr>
        @isset($R['km'])
            <td style="text-align: center"><div class="sub">Kecerdasan majemuk</div><img src="{{ G::dataUri(G::radar(array_values($nama['km'] ?? []), [['nama' => 'Ananda', 'nilai' => array_column($batang('km'), 'nilai')]], 270)) }}" alt="" style="width: 80mm"></td>
        @endisset
        <td style="text-align: center">
            @foreach (['eq' => 'Kecerdasan emosional', 'sq' => 'Kecerdasan spiritual'] as $j => $judul)
                @isset($R[$j])
                    <div class="sub">{{ $judul }}: {{ $R[$j]['kategori_total'] }}</div>
                    <img src="{{ G::dataUri(G::batang($batang($j), 400, 0)) }}" alt="" style="width: 88mm">
                @endisset
            @endforeach
            @if (! isset($R['eq']) && ! isset($R['sq'])) <div class="kecil">Asesmen EQ dan SQ belum tersedia.</div> @endif
        </td>
    </tr></table>

    <div class="bar">Narasi terpadu</div>
    @foreach (['km', 'eq', 'sq', 'penalaran', 'iq'] as $k)@isset($N[$k])<p class="narasi">{{ $N[$k] }}</p>@endisset @endforeach

    @if (isset($R['penalaran']) || $iq !== null)
        <div class="kotak utuh">
            @if ($iq !== null)
                <div class="sub">Hasil psikolog (rahasia, untuk penerima yang berhak)</div>
                <div>Skor IQ: <strong>{{ $iq['skor'] }}</strong> · {{ $iq['klasifikasi'] }}. Disalin dari laporan psikolog tanpa perhitungan ulang.</div>
            @endif
            @isset($R['penalaran'])
                <div class="sub">Skor Penalaran (bukan IQ)</div>
                <div>{{ $R['penalaran']['benar'] }} dari {{ $R['penalaran']['jumlah'] }} soal benar{{ $R['penalaran']['persentil'] === null ? '. Norma kelompok belum tersedia.' : ', persentil '.AngkaId::nilai($R['penalaran']['persentil'], 0).' pada kelompok '.$R['penalaran']['kelompok'].'.' }}</div>
            @endisset
        </div>
    @endif

    @if (array_filter($R['rekomendasi'] ?? []) !== [])
        <div class="utuh">
            <div class="bar">Rekomendasi</div>
            <table class="nilai">
                @foreach (SusunNarasiTerpadu::BIDANG as $k => $judul)
                    @if (($R['rekomendasi'][$k] ?? []) !== [])
                        <tr><td class="isi" style="width: 40mm"><strong>{{ $judul }}</strong></td><td class="isi">@foreach (array_slice($R['rekomendasi'][$k], 0, 3) as $t)<div>• {{ $t }}</div>@endforeach</td></tr>
                    @endif
                @endforeach
            </table>
        </div>
    @endif

    <div class="utuh">
        @isset($N['penutup'])<p class="narasi" style="margin-top: 2mm">{{ $N['penutup'] }}</p>@endisset
        <div class="kecil">{{ $N['disclaimer'] ?? '' }}</div>
        <x-pdf.ttd :qr="$qr" :kolom="[
            ['jabatan' => istilah('wali'), 'nama' => null],
            ['jabatan' => 'Guru BK / Konselor', 'nama' => $bk, 'nomor' => NomorPegawai::label($bkNomor)],
            ['atas' => $tanggal, 'jabatan' => $kop['jabatan'], 'nama' => $kop['kepala'], 'nomor' => NomorPegawai::label($kop['nomor'])],
        ]" />
    </div>
@endsection
