{{-- Kartu Skor Kesehatan Pondok (UI v2, SPEC v1.3 §15A.5): kartu putih, cincin SVG (jalur garis rambut, busur zamrud),
     angka utama tabular + count-up, kategori bersimbol + teks, pil "Perbarui skor" (Action halaman, opsional) & "Lihat Rapor Pondok".
     Nilai akhir (angka & busur) selalu dirender server; nqHitung & muncul.js hanya menganimasikan. --}}
@props(['rapor', 'urlRapor' => null, 'urlKesiapan' => null, 'besar' => false, 'perbarui' => null])
@php
    $kategori = $rapor->kategori();
    $min = \App\Mutu\RaporPondok::MIN_BIDANG;
    $skor = $rapor->skor;
@endphp
<section @class(['nq-skor', 'nq-skor-besar' => $besar, 'nq-skor-'.($kategori?->value ?? 'kosong')]) aria-label="Skor Kesehatan Pondok" data-testid="skor-kesehatan">
    <div class="nq-skor-cincin" @if ($skor !== null) data-nq-cincin="{{ $skor }}" @endif aria-hidden="true">
        <svg viewBox="0 0 120 120">
            <circle class="nq-cincin-jalur" cx="60" cy="60" r="52" pathLength="100" />
            @if ($skor !== null)
                <circle class="nq-cincin-isi" cx="60" cy="60" r="52" pathLength="100" style="stroke-dashoffset: {{ 100 - max(0, min(100, $skor)) }}" />
            @endif
            <g class="nq-cincin-bintang" transform="translate(60 60)">
                <rect x="-7" y="-7" width="14" height="14" /><rect x="-7" y="-7" width="14" height="14" transform="rotate(45)" />
            </g>
        </svg>
    </div>

    <div class="nq-skor-kiri">
        <span class="nq-skor-label">Skor Kesehatan Pondok</span>
        @if ($skor !== null)
            <div class="nq-skor-baris"><span class="nq-skor-angka nq-angka" x-data="nqHitung({{ $skor }})" aria-label="Skor {{ $skor }} dari 100">{{ $skor }}</span><span class="nq-skor-dari">/100</span></div>
            <div><x-nq.status :jenis="$kategori->jenis()">{{ $kategori->getLabel() }}</x-nq.status></div>
        @else
            <span class="nq-skor-angka nq-skor-angka-kosong">—</span>
            <p class="nq-skor-catatan">Skor total tampil setelah minimal {{ $min }} dari 8 bidang memenuhi syarat data. Saat ini <strong class="nq-angka">{{ $rapor->bidangCukup }}</strong> bidang.</p>
        @endif
    </div>

    <div class="nq-skor-kanan">
        <span class="nq-skor-meta nq-angka">{{ $rapor->bidangCukup }}/8 bidang cukup data · dihitung {{ $rapor->dihitungPada->diffForHumans() }}</span>
        <div class="nq-skor-tautan">
            @if ($perbarui && $perbarui->isVisible())
                {{ $perbarui }}
            @endif
            @if ($urlRapor)
                <a href="{{ $urlRapor }}" wire:navigate class="nq-pil-lihat">Lihat Rapor Pondok
                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 10a.75.75 0 0 1 .75-.75h10.64l-3.22-3.22a.75.75 0 1 1 1.06-1.06l4.5 4.5a.75.75 0 0 1 0 1.06l-4.5 4.5a.75.75 0 1 1-1.06-1.06l3.22-3.22H3.75A.75.75 0 0 1 3 10Z" clip-rule="evenodd"/></svg>
                </a>
            @endif
            @if ($urlKesiapan && $rapor->bidangCukup < 8)
                <x-filament::link :href="$urlKesiapan" icon="heroicon-m-clipboard-document-check" size="sm" color="gray">Kesiapan Data</x-filament::link>
            @endif
        </div>
    </div>
</section>
