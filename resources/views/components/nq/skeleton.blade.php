{{-- Skeleton loader --nuqth-surface-2 (SPEC §15A.6 butir 4). --}}
@props(['baris' => 3, 'tinggi' => '3rem'])
<div {{ $attributes->class('nq-daftar') }} aria-hidden="true" style="gap:.5rem">
    @for ($i = 0; $i < $baris; $i++)
        <span class="nq-skeleton" style="height: {{ $tinggi }}; opacity: {{ 1 - $i * 0.18 }}"></span>
    @endfor
</div>
