{{-- Konteks kelas mengikuti mapel yang dipilih (KonteksRombel::untukKelas). --}}
@props(['konteks'])
<div {{ $attributes->class(['nq-op-meta']) }} data-nq-konteks="{{ $konteks['tipe']->value }}">
    <x-nq.rumpun :nilai="$konteks['tipe']" />
    <span>Rombel <strong>{{ $konteks['kelas']->nama }}</strong></span>
    <span>Wali kelas <strong>{{ $konteks['wali'] ?? '—' }}</strong></span>
    <span>Peserta <strong class="nq-angka">{{ count($konteks['peserta']) }}</strong></span>
</div>
