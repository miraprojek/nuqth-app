<x-filament-panels::page>
    <div class="nq-pos nq-op">
        <div class="nq-pos-shift">
            <x-nq.status :jenis="['success' => 'ok', 'warning' => 'warn'][$opname->status->getColor()] ?? 'netral'">{{ $opname->status->getLabel() }}</x-nq.status>
            <span><span class="nq-angka">{{ $jumlah['semua'] - $jumlah['belum'] }}/{{ $jumlah['semua'] }}</span> barang dihitung · <span class="nq-angka">{{ $jumlah['selisih'] }}</span> berselisih</span>
            @if ($opname->catatan)<span>Catatan: {{ $opname->catatan }}</span>@endif
        </div>

        @if ($bisaHitung)
            <section class="nq-pos-kiri" aria-label="Hitung barang">
                @if ($dipilih)
                    <form wire:submit="simpan" class="nq-op-isi" x-data x-init="$nextTick(() => $refs.fisik.focus())" wire:key="isi-{{ $dipilih->id }}">
                        <strong class="nq-pos-santri-judul">{{ $dipilih->nama }}</strong>
                        <span class="nq-kode">{{ $dipilih->barcode ?? $dipilih->kode }}</span>
                        <label class="nq-pos-uang"><span>Jumlah di rak ({{ $dipilih->satuan }})</span>
                            <input x-ref="fisik" type="number" min="0" inputmode="numeric" wire:model="fisik" class="nq-pos-input nq-angka" @error('fisik') aria-invalid="true" @enderror>
                        </label>
                        @error('fisik')<x-nq.status jenis="danger">{{ $message }}</x-nq.status>@enderror
                        <label class="nq-pos-uang"><span>Catatan (opsional)</span><input type="text" maxlength="255" wire:model="catatan" class="nq-pos-input" placeholder="mis. kemasan rusak"></label>
                        <div class="nq-pos-aksi">
                            <button type="button" class="nq-pos-tombol" wire:click="batalPilih">Batal</button>
                            <button type="submit" class="nq-pos-tombol nq-pos-tombol-primer">Simpan hitungan</button>
                        </div>
                    </form>
                @else
                    <form wire:submit="pindai" class="nq-pos-pindai">
                        <label for="nq-op-kode"><span>Pindai barcode, atau ketuk barang di daftar</span></label>
                        <div>
                            <input id="nq-op-kode" type="text" wire:model="kode" autocomplete="off" autofocus class="nq-pos-input" placeholder="Pindai di sini…">
                            <button type="submit" class="nq-pos-tombol nq-pos-tombol-primer">Cari</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif

        <section class="nq-pos-kiri" aria-label="Daftar barang">
            <div class="nq-op-saring" role="group" aria-label="Saring daftar">
                @foreach (['semua' => 'Semua', 'belum' => 'Belum', 'selisih' => 'Selisih'] as $kunci => $label)
                    <button type="button" wire:click="$set('saring', '{{ $kunci }}')" aria-pressed="{{ $saring === $kunci ? 'true' : 'false' }}" @class(['nq-pos-pilih', 'is-aktif' => $saring === $kunci])>{{ $label }} <span class="nq-angka">{{ $jumlah[$kunci] }}</span></button>
                @endforeach
            </div>
            <ul class="nq-op-daftar">
                @forelse ($baris as $b)
                    @php
                        $i = $b['item'];
                        $selisih = $i === null ? null : $i->stok_fisik - $i->stok_buku;
                    @endphp
                    <li wire:key="b-{{ $b['produk']->id }}">
                        <button type="button" wire:click="pilih({{ $b['produk']->id }})" @disabled(! $bisaHitung)>
                            <span class="nq-op-nama"><strong>{{ $b['produk']->nama }}</strong><small class="nq-kode">{{ $b['produk']->barcode ?? $b['produk']->kode }}</small></span>
                            <span class="nq-op-hasil">
                                @if ($i === null)
                                    <x-nq.status jenis="netral">Belum</x-nq.status>
                                @elseif ($i->hitung_ulang)
                                    <x-nq.status jenis="danger">Hitung ulang</x-nq.status>
                                @elseif ($selisih === 0)
                                    <x-nq.status jenis="ok">Cocok</x-nq.status><small class="nq-angka">{{ $i->stok_fisik }} {{ $b['produk']->satuan }}</small>
                                @else
                                    <x-nq.status jenis="warn">{{ $selisih < 0 ? 'Kurang' : 'Lebih' }} {{ abs($selisih) }}</x-nq.status><small class="nq-angka">fisik {{ $i->stok_fisik }} · buku {{ $i->stok_buku }}</small>
                                @endif
                            </span>
                        </button>
                    </li>
                @empty
                    <li><x-nq.empty-state judul="Tidak ada barang">Tidak ada barang pada saringan ini.</x-nq.empty-state></li>
                @endforelse
            </ul>
        </section>
    </div>
</x-filament-panels::page>
