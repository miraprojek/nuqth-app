{{-- Batang progres ramping (UI v2, pola sub-halaman §15A.5). Warna status SELALU didampingi teks/ikon di sekitarnya;
     nilai dibulatkan & dibatasi 0–100. Pemakaian: <x-nq.progres :nilai="72" jenis="ok" label="Pemeriksaan aman" /> --}}
@props(['nilai' => 0, 'jenis' => 'ok', 'label' => null])
@php $n = max(0, min(100, (int) round((float) $nilai))); @endphp
<div {{ $attributes->class(['nq-progres', 'nq-progres-'.$jenis]) }} role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $n }}" @if ($label) aria-label="{{ $label }}" @endif>
    <span style="width: {{ $n }}%"></span>
</div>
