@include('dokumen.ujian._kop')
<div class="judul">{{ mb_strtoupper($judul) }}</div>
<div class="subjudul">{{ $event->nama }} · {{ $event->tanggal_mulai->translatedFormat('d M') }}–{{ $event->tanggal_selesai->translatedFormat('d M Y') }}@isset($tambahan) · {{ $tambahan }}@endisset</div>
