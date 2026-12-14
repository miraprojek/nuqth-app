@php
    use App\Support\Dokumen\ArabPdf;
    use App\Support\Tahfidz\HitungTahfidz;
    use App\Support\Tahfidz\Mushaf;
    $p = $progres;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Raport Tahfidz — {{ $santri->nama }}</title>
@include('dokumen._gaya-akademik')
<style>
    table.juz { width: 100%; border-collapse: separate; border-spacing: 1.2mm; }
    table.juz td { width: 10%; border: 1px solid #D9EAE7; text-align: center; padding: 1.2mm .5mm; font-size: 7.5pt; }
    table.juz td.penuh { background: #D4AF37; color: #0B2824; border-color: #B8962E; font-weight: bold; }
    table.juz td.sebagian { background: #E5F6F4; color: #0B2824; }
    table.juz td.target { border: 1.5px solid #006D63; }
    .nomor-juz { font-size: 9pt; font-weight: bold; display: block; }
    .ringkas td { text-align: center; padding: 2mm; border: 1px solid #D9EAE7; }
    .ringkas .besar { font-size: 15pt; font-weight: bold; color: #006D63; display: block; }
</style>
</head>
<body>
@include('dokumen._kop-akademik')

<h1>RAPORT TAHFIDZ AL-QUR'AN</h1>
<div class="sub">{!! ArabPdf::tampil('تقرير تحفيظ القرآن الكريم') !!}</div>

<table class="data">
    <tr><td class="l">Nama</td><td>{{ $santri->nama }}</td><td class="l">NIS</td><td>{{ $santri->nis }}</td></tr>
    <tr><td class="l">Kelas</td><td>{{ $santri->kelas?->nama ?? '—' }}</td><td class="l">Level BTQ</td><td>{{ $p['btq']?->level?->nama ?? '—' }}</td></tr>
    <tr><td class="l">Target</td><td colspan="3">{{ $p['target'] ?? 'Belum ditetapkan' }}</td></tr>
</table>

<h2>Ringkasan capaian</h2>
<table class="grid ringkas">
    <tr>
        <td><span class="besar angka" style="text-align:center">{{ $p['juz_penuh'] }}</span>juz penuh</td>
        <td><span class="besar angka" style="text-align:center">{{ number_format($p['ayat_hafal'], 0, ',', '.') }}</span>dari {{ number_format(Mushaf::JUMLAH_AYAT, 0, ',', '.') }} ayat</td>
        <td><span class="besar angka" style="text-align:center">{{ number_format($p['persen_total'], 1, ',', '.') }}%</span>dari 30 juz</td>
        <td><span class="besar angka" style="text-align:center">{{ $p['persen_target'] === null ? '—' : number_format($p['persen_target'], 1, ',', '.').'%' }}</span>dari target</td>
    </tr>
</table>

<h2>Peta 30 juz</h2>
<table class="juz">
    @foreach (array_chunk($juz, 10) as $baris)
        <tr>
            @foreach ($baris as $j)
                @php
                    $hafal = $p['per_juz'][$j['juz'] - 1] ?? 0;
                    $persen = HitungTahfidz::persenJuz($j['juz'], $hafal);
                    $kelas = $persen >= 100 ? 'penuh' : ($persen > 0 ? 'sebagian' : '');
                @endphp
                <td class="{{ $kelas }} {{ in_array($j['juz'], $p['juz_target'], true) ? 'target' : '' }}">
                    <span class="nomor-juz">{{ $j['juz'] }}</span>{{ $persen }}%
                </td>
            @endforeach
        </tr>
    @endforeach
</table>
<p class="kecil">Kotak emas = juz hafal penuh; bergaris toska = juz target tahun ini.</p>

<h2>Ujian tasmi'</h2>
@if ($p['tasmi']->isEmpty())
    <p class="kecil">Belum ada ujian tasmi'.</p>
@else
    <table class="grid">
        <tr><th>Juz</th><th>Tanggal</th><th>Kelancaran</th><th>Tajwid</th><th>Fashahah</th><th>Nilai</th><th>Predikat</th></tr>
        @foreach ($p['tasmi'] as $t)
            <tr>
                <td class="tengah">{{ $t->juz }}</td>
                <td>{{ $t->tanggal->translatedFormat('j M Y') }}</td>
                <td class="angka">{{ $t->nilai_kelancaran }}</td>
                <td class="angka">{{ $t->nilai_tajwid }}</td>
                <td class="angka">{{ $t->nilai_fashahah }}</td>
                <td class="angka">{{ number_format((float) $t->nilai_akhir, 1, ',', '.') }}</td>
                <td class="{{ $t->lulus ? 'tuntas' : 'belum' }}">{{ $t->predikat }}</td>
            </tr>
        @endforeach
    </table>
@endif

<h2>Setoran terakhir</h2>
@if ($p['setoran']->isEmpty())
    <p class="kecil">Belum ada setoran.</p>
@else
    <table class="grid">
        <tr><th>Tanggal</th><th>Jenis</th><th>Rentang</th><th>Ayat</th><th>Nilai</th><th>Predikat</th></tr>
        @foreach ($p['setoran'] as $s)
            <tr>
                <td>{{ $s->tanggal->translatedFormat('j M Y') }}</td>
                <td>{{ $s->jenis->getLabel() }}</td>
                <td>{{ $s->rentang() }}</td>
                <td class="angka">{{ $s->jumlah_ayat }}</td>
                <td class="angka">{{ number_format(($s->nilai_kelancaran + $s->nilai_tajwid) / 2, 1, ',', '.') }}</td>
                <td class="{{ $s->lulus ? 'tuntas' : 'belum' }}">{{ $s->predikat }}</td>
            </tr>
        @endforeach
    </table>
@endif

<table class="ttd">
    <tr>
        <td>{{ istilah('wali') }}<div class="ruang"></div>( ........................ )</td>
        <td>{{ $pondok['kota'] !== '' ? $pondok['kota'].', ' : '' }}{{ $tanggal }}<br>Koordinator Tahfidz<div class="ruang"></div>( ........................ )</td>
    </tr>
</table>
</body>
</html>
