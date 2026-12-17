{{--
    Lencana tingkat risiko AI Agent (SPEC §15A.2, D-127): warna token --risk-r* + TEPAT SATU simbol + teks.
    R0 ○ Baca · R1 ● Tulis ringan · R2 ▲ Butuh persetujuan (latar kuningan lembut, garis Kuningan, teks Obsidian —
    tidak pernah teks putih di Kuningan) · R3 ✕ Manusia saja.
--}}
@props(['risiko' => 'R0', 'ringkas' => false])
@php
    $kode = $risiko instanceof \App\Agent\Risk ? $risiko->value : strtoupper((string) $risiko);
    $label = ['R0' => 'Baca', 'R1' => 'Tulis ringan', 'R2' => 'Butuh persetujuan', 'R3' => 'Manusia saja'][$kode] ?? $kode;
    $simbol = ['R0' => '○', 'R1' => '●', 'R2' => '▲', 'R3' => '✕'][$kode] ?? '○';
@endphp
<span {{ $attributes->class(['nq-risiko', 'nq-risiko-'.strtolower($kode)]) }} title="{{ $kode }} · {{ $label }}">
    <span class="nq-risiko-simbol" aria-hidden="true">{{ $simbol }}</span>
    <span class="nq-risiko-kode">{{ $kode }}</span>@unless ($ringkas)<span class="nq-risiko-label">{{ $label }}</span>@else<span class="sr-only">{{ $label }}</span>@endunless
</span>
