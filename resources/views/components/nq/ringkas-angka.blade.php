{{-- Kartu ringkasan sub-halaman (UI v2, §15A.5): label kecil, angka utama besar tabular, keterangan, lalu slot
     (mis. batang progres + legenda status). Pemakaian: <x-nq.ringkas-angka label="…" nilai="24/25" ket="…">…</x-nq.ringkas-angka> --}}
@props(['label', 'nilai', 'ket' => null])
<section {{ $attributes->class(['nq-ringkas']) }} aria-label="{{ $label }}">
    <span class="nq-ringkas-label">{{ $label }}</span>
    <strong class="nq-ringkas-nilai nq-angka">{{ $nilai }}</strong>
    @if ($ket)
        <span class="nq-ringkas-ket">{{ $ket }}</span>
    @endif
    @if (! $slot->isEmpty())
        <div class="nq-ringkas-isi">{{ $slot }}</div>
    @endif
</section>
