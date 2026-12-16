{{-- Kartu Skor Kesehatan Pondok (Zona Showcase §15A.8): angka utama tegas, count-up halus, kategori bersimbol + teks. --}}
@props(['rapor', 'urlRapor' => null, 'urlKesiapan' => null, 'besar' => false])
@php
    $kategori = $rapor->kategori();
    $min = \App\Mutu\RaporPondok::MIN_BIDANG;
@endphp
<section @class(['nq-skor', 'nq-skor-besar' => $besar, 'nq-skor-'.($kategori?->value ?? 'kosong')]) aria-label="Skor Kesehatan Pondok" data-testid="skor-kesehatan">
    <div class="nq-skor-kiri">
        <span class="nq-skor-label">Skor Kesehatan Pondok</span>
        @if ($rapor->skor !== null)
            <div class="nq-skor-baris"><span class="nq-skor-angka nq-angka" x-data="nqHitung({{ $rapor->skor }})" aria-label="Skor {{ $rapor->skor }} dari 100">{{ $rapor->skor }}</span><span class="nq-skor-dari">/100</span></div>
            <div><x-nq.status :jenis="$kategori->jenis()">{{ $kategori->getLabel() }}</x-nq.status></div>
        @else
            <span class="nq-skor-angka nq-skor-angka-kosong">—</span>
            <p class="nq-skor-catatan">Skor total tampil setelah minimal {{ $min }} dari 8 bidang memenuhi syarat data. Saat ini <strong class="nq-angka">{{ $rapor->bidangCukup }}</strong> bidang.</p>
        @endif
    </div>
    <div class="nq-skor-kanan">
        <span class="nq-skor-meta nq-angka">{{ $rapor->bidangCukup }}/8 bidang cukup data · dihitung {{ $rapor->dihitungPada->diffForHumans() }}</span>
        <div class="nq-skor-tautan">
            @if ($urlRapor)
                <x-filament::link :href="$urlRapor" icon="heroicon-m-arrow-right" icon-position="after" size="sm">Buka Rapor Pondok</x-filament::link>
            @endif
            @if ($urlKesiapan && $rapor->bidangCukup < 8)
                <x-filament::link :href="$urlKesiapan" icon="heroicon-m-clipboard-document-check" size="sm" color="gray">Kesiapan Data</x-filament::link>
            @endif
        </div>
    </div>
</section>
