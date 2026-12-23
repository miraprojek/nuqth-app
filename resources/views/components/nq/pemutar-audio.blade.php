@props(['url', 'label', 'durasi' => null])
{{-- Hanya memutar: tanpa tombol unduh bawaan peramban. Berkasnya privat dan dikirim lewat rute berizin. --}}
<div {{ $attributes->class('nq-pemutar') }}>
    <audio controls controlsList="nodownload noplaybackrate" preload="none" src="{{ $url }}" aria-label="{{ $label }}" oncontextmenu="return false"></audio>
    @if ($durasi)<span class="nq-angka nq-pemutar-durasi">{{ $durasi }}</span>@endif
</div>
