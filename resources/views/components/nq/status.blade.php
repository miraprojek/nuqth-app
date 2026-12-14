{{-- Lencana lampu lalu lintas: warna + ikon + teks (SPEC §15A.3 butir 3). jenis: ok|warn|danger|info|netral|toska --}}
@props(['jenis' => 'netral'])
@php
    $kelas = ['ok' => 'nq-l-hijau', 'warn' => 'nq-l-kuning', 'danger' => 'nq-l-merah', 'info' => 'nq-l-biru', 'netral' => 'nq-l-abu', 'toska' => 'nq-l-toska'][$jenis] ?? 'nq-l-abu';
@endphp
<span {{ $attributes->class(['nq-lencana', $kelas]) }}>{{ $slot }}</span>
