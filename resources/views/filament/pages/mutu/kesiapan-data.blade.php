<x-filament-panels::page>
    <div class="nq nq-dasbor">
        <div class="nq-ku-skor" role="status">
            <div class="nq-ku-skor-hijau"><x-nq.status jenis="ok">Terpenuhi</x-nq.status><strong class="nq-angka">{{ $rapor->bidangCukup }}</strong>bidang</div>
            <div class="nq-ku-skor-kuning"><x-nq.status jenis="warn">Data kurang</x-nq.status><strong class="nq-angka">{{ 8 - $rapor->bidangCukup }}</strong>bidang</div>
        </div>

        <section class="nq-ku-kategori" aria-label="Kesiapan data per bidang">
            @foreach ($rapor->indikator as $i)
                @php $ind = $indikator[$i->key] ?? null; $url = $ind?->tautan(); @endphp
                <div class="nq-ku-cek {{ $i->cukup ? 'nq-ku-cek-hijau' : 'nq-ku-cek-kuning' }}" wire:key="siap-{{ $i->key }}" data-testid="siap-{{ $i->key }}">
                    <x-nq.status :jenis="$i->cukup ? 'ok' : 'warn'">{{ $i->cukup ? 'Terpenuhi' : 'Data kurang' }}</x-nq.status>
                    <div>
                        <span class="nq-ku-cek-judul">{{ $i->label }}</span>
                        <span class="nq-ku-cek-pesan">Syarat: {{ $ind?->syaratMinimum() }}</span>
                        <span class="nq-ku-cek-pesan">{{ $i->cukup ? $i->keterangan : $i->kekurangan }}</span>
                    </div>
                    @if (! $i->cukup && $url)
                        <x-filament::link :href="$url" icon="heroicon-m-arrow-right" icon-position="after" size="sm">Buka {{ $ind->menu() }}</x-filament::link>
                    @else
                        <span></span>
                    @endif
                </div>
            @endforeach
        </section>
    </div>
</x-filament-panels::page>
