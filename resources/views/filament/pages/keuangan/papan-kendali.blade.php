<x-filament-panels::page>
    {{-- Papan Kendali Keuangan — contoh pola sub-halaman UI v2 (SPEC v1.3 §15A.5): kartu ringkasan + progres ramping,
         baris 5 pintasan, lalu daftar pemeriksaan per kategori dalam kartu putih. Lampu selalu bersimbol + teks. --}}
    @php
        $total = max(1, array_sum($hitung));
        $pintasan = array_values(array_filter([
            isset($tautan['tagihan']) ? ['label' => 'Tagihan', 'url' => $tautan['tagihan'], 'ikon' => 'tagihan'] : null,
            isset($tautan['pembayaran']) ? ['label' => 'Pembayaran', 'url' => $tautan['pembayaran'], 'ikon' => 'keuangan'] : null,
            isset($tautan['bukti_transfer']) ? ['label' => 'Bukti transfer', 'url' => $tautan['bukti_transfer'], 'ikon' => 'transfer'] : null,
            isset($tautan['kas']) ? ['label' => 'Kas', 'url' => $tautan['kas'], 'ikon' => 'kas'] : null,
            isset($tautan['jurnal']) ? ['label' => 'Jurnal', 'url' => $tautan['jurnal'], 'ikon' => 'jurnal'] : null,
        ]));
    @endphp
    <div class="nq-ku nq-sub">
        <div class="nq-sub-atas">
            <x-nq.ringkas-angka label="Pemeriksaan aman" :nilai="$hitung['hijau'].'/'.array_sum($hitung)" ket="Pemeriksaan otomatis integritas pembukuan">
                <div class="nq-ku-skor" role="status" aria-label="Ringkasan hasil pemeriksaan">
                    <div class="nq-ku-skor-merah"><x-nq.status jenis="danger">✕ Bermasalah</x-nq.status><strong class="nq-angka">{{ $hitung['merah'] }}</strong>pemeriksaan</div>
                    <div class="nq-ku-skor-kuning"><x-nq.status jenis="warn">! Perlu perhatian</x-nq.status><strong class="nq-angka">{{ $hitung['kuning'] }}</strong>pemeriksaan</div>
                    <div class="nq-ku-skor-hijau"><x-nq.status jenis="ok">✓ Aman</x-nq.status><strong class="nq-angka">{{ $hitung['hijau'] }}</strong>pemeriksaan</div>
                </div>
                <div class="nq-progres-tumpuk" aria-hidden="true">
                    <span class="nq-progres-danger" style="width: {{ round($hitung['merah'] / $total * 100, 2) }}%"></span>
                    <span class="nq-progres-warn" style="width: {{ round($hitung['kuning'] / $total * 100, 2) }}%"></span>
                    <span class="nq-progres-ok" style="width: {{ round($hitung['hijau'] / $total * 100, 2) }}%"></span>
                </div>
                <dl class="nq-ringkas-ikhtisar">
                    @foreach ($ikhtisar as $i)
                        <div><dt>{{ $i[0] }}</dt><dd class="nq-angka">{{ $i[1] }}</dd></div>
                    @endforeach
                </dl>
            </x-nq.ringkas-angka>

            <x-nq.pintasan-baris :item="$pintasan" judul="Pintasan keuangan" />
        </div>

        @foreach ($perKategori as $kategori => $daftar)
            @php
                $aman = count(array_filter($daftar, fn ($h) => $h->lampu === \App\Enums\Lampu::Hijau));
                $persen = $aman / max(1, count($daftar)) * 100;
                $jenis = $aman === count($daftar) ? 'ok' : (collect($daftar)->contains(fn ($h) => $h->lampu === \App\Enums\Lampu::Merah) ? 'danger' : 'warn');
            @endphp
            <section class="nq-ku-kategori" aria-label="{{ $kategori }}">
                <header class="nq-ku-kategori-kepala">
                    <h3>{{ $kategori }}</h3>
                    <span class="nq-ku-kategori-hitung nq-angka">{{ $aman }}/{{ count($daftar) }} aman</span>
                    <x-nq.progres :nilai="$persen" :jenis="$jenis" :label="$kategori.': '.$aman.' dari '.count($daftar).' pemeriksaan aman'" />
                </header>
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
