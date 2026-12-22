@include('dokumen._kop-akademik', ['unitNama' => $event->unit?->nama])
<h1>{{ mb_strtoupper($judul) }}</h1>
<div class="sub">{{ $event->nama }} · {{ $event->tanggal_mulai->translatedFormat('d M') }}–{{ $event->tanggal_selesai->translatedFormat('d M Y') }}@isset($tambahan) · {{ $tambahan }}@endisset</div>
