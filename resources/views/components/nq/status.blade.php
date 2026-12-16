{{--
    Lencana lampu lalu lintas: warna + TEPAT SATU simbol + teks (SPEC §15A.3 butir 5, D-115).
    jenis: ok|warn|danger|info|netral|zamrud (alias lama: toska).
    Komponen inilah pemilik simbol: simbol teks di awal slot (✓ ✗ ! ▲ …) dibuang, lalu satu simbol per jenis
    disisipkan sebagai .nq-lencana-simbol. Di panel, ikon SVG ::before (kehadiran.css) menggantikannya dan
    teks simbol disembunyikan; di konteks tanpa CSS mask (PDF dompdf) simbol teks itulah yang tampil.
--}}
@props(['jenis' => 'netral'])
@php
    $jenis = $jenis === 'toska' ? 'zamrud' : $jenis;
    $kelas = ['ok' => 'nq-l-hijau', 'warn' => 'nq-l-kuning', 'danger' => 'nq-l-merah', 'info' => 'nq-l-biru', 'netral' => 'nq-l-abu', 'zamrud' => 'nq-l-toska'][$jenis] ?? 'nq-l-abu';
    $simbol = ['ok' => '✓', 'warn' => '▲', 'danger' => '✕', 'info' => 'ⓘ'][$jenis] ?? '○';
    $isi = preg_replace('/^(\s|&nbsp;)*[✓✔✗✕✖!▲⚠ⓘ—](\x{FE0F})?(\s|&nbsp;)*/u', '', (string) $slot, 1) ?? (string) $slot;
@endphp
<span {{ $attributes->class(['nq-lencana', $kelas]) }}><span class="nq-lencana-simbol" aria-hidden="true">{{ $simbol }}</span>{!! $isi !!}</span>
