<div class="judul-garis">SURAT TUGAS</div>
<div class="nomor-surat">Nomor: {{ $nomor }}</div>
@if ($i['dasar'])<p>Dasar: {{ $i['dasar'] }}</p>@endif
<p>Yang bertanda tangan di bawah ini, {{ $d['penandatangan']['jabatan'] }} {{ $d['kop']['lembaga'] }}, menugaskan kepada:</p>
<table class="nilai" style="margin-bottom: 3mm">
    <thead><tr><th style="width: 8mm">No</th><th>Nama</th><th style="width: 50mm">NIY/NIP</th><th style="width: 55mm">Jabatan</th></tr></thead>
    <tbody>
    @foreach ($i['pegawai'] as $p)
        <tr @class(['zebra' => $loop->even])><td class="n">{{ $loop->iteration }}</td><td class="kiri-teks">{{ $p['nama'] }}</td><td class="kiri-teks">{{ $p['nomor'] ?: '–' }}</td><td class="kiri-teks">{{ $p['jabatan'] }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="data">
    <tr><td class="l">Perihal</td><td class="t">:</td><td>{{ $d['perihal'] }}</td></tr>
    @if ($i['tempat'])<tr><td class="l">Tempat</td><td class="t">:</td><td>{{ $i['tempat'] }}</td></tr>@endif
    @if ($i['mulai'])<tr><td class="l">Waktu</td><td class="t">:</td><td>{{ $i['mulai']['masehi'] }} M / {{ $i['mulai']['hijriah'] }}@if ($i['selesai'] && $i['selesai']['iso'] !== $i['mulai']['iso']) sampai {{ $i['selesai']['masehi'] }} M / {{ $i['selesai']['hijriah'] }}@endif</td></tr>@endif
</table>
@foreach (preg_split('/\R+/', trim($i['uraian'])) as $t)<p>{{ $t }}</p>@endforeach
<p>Demikian surat tugas ini dibuat untuk dilaksanakan dengan sebaik-baiknya.</p>
@include('dokumen.surat._ttd', ['atas' => new \Illuminate\Support\HtmlString(e($d['kop']['kota'].', '.$d['tanggal']['masehi']).' M<br>'.e($d['tanggal']['hijriah']))])
