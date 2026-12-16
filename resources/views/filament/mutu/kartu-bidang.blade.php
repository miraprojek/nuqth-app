{{-- Kartu satu bidang Rapor Pondok: skor tabular, kategori bersimbol + teks, atau keterangan data kurang. --}}
@props(['i', 'rinci' => false, 'indikator' => null])
@php $kategori = $i->kategori(); @endphp
<article class="nq-bidang nq-bidang-{{ $kategori?->value ?? 'kosong' }}" wire:key="bidang-{{ $i->key }}" data-testid="bidang-{{ $i->key }}">
    <header>
        <h4>{{ $i->label }}</h4>
        @if ($kategori)
            <x-nq.status :jenis="$kategori->jenis()">{{ $kategori->getLabel() }}</x-nq.status>
        @else
            <x-nq.status jenis="netral">Data belum cukup</x-nq.status>
        @endif
    </header>
    <div class="nq-bidang-angka nq-angka">
        @if ($i->skor !== null)
            <span x-data="nqHitung({{ $i->skor }})">{{ $i->skor }}</span><small>/100</small>
        @else
            <span class="nq-bidang-kosong">—</span>
        @endif
    </div>
    <p class="nq-bidang-ket">{{ $i->cukup ? $i->keterangan : $i->kekurangan }}</p>
    @if ($rinci && $indikator)
        <dl class="nq-bidang-rinci">
            <div><dt>Rumus</dt><dd>{{ $indikator->rumus() }}</dd></div>
            <div><dt>Syarat data</dt><dd>{{ $indikator->syaratMinimum() }}</dd></div>
        </dl>
    @endif
</article>
