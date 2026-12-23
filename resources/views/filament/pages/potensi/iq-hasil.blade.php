<div class="nq nq-pot-narasi">
    <p>Skor IQ: <strong class="nq-angka">{{ $d['skor'] }}</strong> · {{ $d['klasifikasi'] }}</p>
    @if ($d['aspek'] !== [])<ul>@foreach ($d['aspek'] as $a)<li>{{ $a['nama'] }}: {{ $a['nilai'] }}</li>@endforeach</ul>@endif
    @if ($d['rekomendasi'])<p>{{ $d['rekomendasi'] }}</p>@endif
    <p class="nq-pot-redup">Disalin dari laporan psikolog, tidak dihitung ulang.</p>
</div>
