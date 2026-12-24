@php
    use App\Support\Surat\RedaksiSurat;
    $huruf = fn (int $n): string => chr(97 + $n).'.';
    $angka = fn (int $n): string => ($n + 1).'.';
    $ditetapkan = new \Illuminate\Support\HtmlString('Ditetapkan di '.e($d['kop']['kota']).'<br>Pada tanggal '.e($d['tanggal']['masehi']).' M<br>Bertepatan '.e($d['tanggal']['hijriah']));
@endphp
<div class="judul-garis">SURAT KEPUTUSAN<br>{{ mb_strtoupper($d['penandatangan']['jabatan'].' '.$d['kop']['lembaga']) }}</div>
<div class="nomor-surat">Nomor: {{ $nomor }}</div>
<div class="tengah" style="font-weight: bold; margin-bottom: 3mm">TENTANG<br>{{ mb_strtoupper($i['tentang']) }}@if ($i['susulan'])<br><span style="font-weight: normal">(Susulan SK Nomor {{ $i['nomor_induk'] }})</span>@endif</div>
<p>Dengan senantiasa mengharap rida Allah Subhanahu wa Ta'ala, {{ $d['penandatangan']['jabatan'] }} {{ $d['kop']['lembaga'] }}:</p>
<table class="butir">
    @foreach ([['Menimbang', $i['menimbang'], $huruf], ['Mengingat', $i['mengingat'], $angka], ['Memperhatikan', $i['memperhatikan'], $angka]] as [$label, $daftar, $tanda])
        @foreach ($daftar as $n => $t)
            <tr><td class="l">{{ $n === 0 ? $label : '' }}</td><td class="t">{{ $n === 0 ? ':' : '' }}</td><td class="k">{{ count($daftar) > 1 ? $tanda($n) : '' }}</td><td>{{ $t }}</td></tr>
        @endforeach
    @endforeach
</table>
<div class="tengah" style="font-weight: bold; margin: 2.5mm 0 2mm">MEMUTUSKAN</div>
<table class="butir">
    <tr><td class="l">Menetapkan</td><td class="t">:</td><td><strong>{{ mb_strtoupper($i['tentang']) }}</strong></td></tr>
    @foreach ($i['diktum'] as $n => $t)
        <tr><td class="l">{{ RedaksiSurat::DIKTUM[$n] }}</td><td class="t">:</td><td>{{ $t }}</td></tr>
    @endforeach
</table>
@include('dokumen.surat._ttd', ['atas' => $ditetapkan, 'qr' => $qr])
@if ($i['tembusan'] !== [])
    <div class="tembusan utuh"><strong>Tembusan:</strong>@foreach ($i['tembusan'] as $n => $t)<br>{{ $n + 1 }}. {{ $t }}@endforeach</div>
@endif

<div class="lampiran">
    <table class="data">
        <tr><td class="l">Lampiran</td><td class="t">:</td><td>Surat Keputusan {{ $d['penandatangan']['jabatan'] }} {{ $d['kop']['lembaga'] }}</td></tr>
        <tr><td class="l">Nomor</td><td class="t">:</td><td>{{ $nomor }}</td></tr>
        <tr><td class="l">Tanggal</td><td class="t">:</td><td>{{ $d['tanggal']['masehi'] }} M / {{ $d['tanggal']['hijriah'] }}</td></tr>
        <tr><td class="l">Tentang</td><td class="t">:</td><td>{{ $i['tentang'] }}</td></tr>
    </table>
    <div class="judul" style="margin-bottom: 2mm">SUSUNAN PENGURUS{{ $i['susulan'] ? ' SUSULAN' : '' }} MASA KHIDMAT {{ $i['masa'] }}</div>
    @php($akhir = array_splice($i['lampiran'], -min(3, count($i['lampiran']))))
    @foreach ([$i['lampiran'], $akhir] as $bagian => $baris)
        @if ($bagian === 1)<div class="utuh">@endif
        @if ($baris !== [])
        <table class="nilai" style="table-layout: fixed">
            @if ($bagian === 0 || $i['lampiran'] === [])
                <thead><tr><th style="width: 8mm">No</th><th style="width: 40mm">Divisi/Unsur</th><th style="width: 46mm">Jabatan</th><th>Nama Lengkap</th><th style="width: 38mm">Keterangan</th></tr></thead>
            @endif
            <tbody>
            @foreach ($baris as $b)
                <tr @class(['zebra' => $b['no'] % 2 === 0])><td class="n" style="width: 8mm">{{ $b['no'] }}</td><td class="kiri-teks" style="width: 40mm">{{ $b['divisi'] }}</td><td class="kiri-teks" style="width: 46mm">{{ $b['jabatan'] }}</td><td @class(['kiri-teks', 'belum' => $b['kosong']])>{{ $b['nama'] }}</td><td class="kiri-teks" style="width: 38mm">{{ $b['keterangan'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
        @endif
    @endforeach
        <div class="kecil" style="margin: 1.2mm 0 2mm">{{ $i['hitung']['posisi'] }} posisi, {{ $i['hitung']['terisi'] }} terisi{{ $i['hitung']['kosong'] > 0 ? ', '.$i['hitung']['kosong'].' belum ditetapkan dan menunggu SK susulan' : '' }}.</div>
        @include('dokumen.surat._ttd', ['atas' => $ditetapkan, 'qr' => null])
    </div>
</div>
