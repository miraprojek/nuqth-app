<x-filament-panels::page>
    <div class="nq-ku">
        <div class="nq-ku-skor" role="status" aria-label="Ringkasan hasil pemeriksaan">
            <div class="nq-ku-skor-merah"><x-nq.status jenis="danger">✕ Bermasalah</x-nq.status><strong>{{ $hitung['merah'] }}</strong>pemeriksaan</div>
            <div class="nq-ku-skor-kuning"><x-nq.status jenis="warn">! Perlu perhatian</x-nq.status><strong>{{ $hitung['kuning'] }}</strong>pemeriksaan</div>
            <div class="nq-ku-skor-hijau"><x-nq.status jenis="ok">✓ Aman</x-nq.status><strong>{{ $hitung['hijau'] }}</strong>pemeriksaan</div>
            @foreach ($ikhtisar as $i)
                <div><span>{{ $i[0] }}</span><strong>{{ $i[1] }}</strong></div>
            @endforeach
        </div>

        @foreach ($perKategori as $kategori => $daftar)
            <section class="nq-ku-kategori" aria-label="{{ $kategori }}">
                <h3>{{ $kategori }}</h3>
                @foreach ($daftar as $h)
                    <div class="nq-ku-cek nq-ku-cek-{{ $h->lampu->value }}" wire:key="cek-{{ $h->kunci }}">
                        <x-nq.status :jenis="$h->lampu->jenis()">{{ $h->lampu->simbol() }} {{ $h->lampu->getLabel() }}</x-nq.status>
                        <div>
                            <span class="nq-ku-cek-judul">{{ $h->judul }}</span>
                            <span class="nq-ku-cek-pesan">{{ $h->pesan }}</span>
                        </div>
                        @if ($h->lampu !== \App\Enums\Lampu::Hijau && isset($tautan[$h->tautan ?? '']))
                            <x-filament::link :href="$tautan[$h->tautan]" icon="heroicon-o-arrow-right" icon-position="after" size="sm">Tindak lanjuti</x-filament::link>
                        @else
                            <span></span>
                        @endif
                    </div>
                @endforeach
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
