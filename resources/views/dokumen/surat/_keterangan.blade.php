<div class="judul-garis">{{ mb_strtoupper($d['perihal']) }}</div>
<div class="nomor-surat">Nomor: {{ $nomor }}</div>
<p>Yang bertanda tangan di bawah ini, {{ $d['penandatangan']['jabatan'] }} {{ $d['kop']['lembaga'] }}, menerangkan bahwa:</p>
<table class="data">
    @foreach ($i['subjek'] as [$l, $v])<tr><td class="l">{{ $l }}</td><td class="t">:</td><td><strong>{{ $v }}</strong></td></tr>@endforeach
</table>
@foreach (preg_split('/\R+/', trim($i['uraian'])) as $t)<p>{{ $t }}</p>@endforeach
@if ($i['keperluan'])<p>Surat ini diterbitkan untuk keperluan: {{ $i['keperluan'] }}.</p>@endif
@include('dokumen.surat._ttd', ['atas' => new \Illuminate\Support\HtmlString(e($d['kop']['kota'].', '.$d['tanggal']['masehi']).' M<br>'.e($d['tanggal']['hijriah']))])
