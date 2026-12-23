<x-filament-panels::page>
    @php($rp = fn (int $n): string => 'Rp' . number_format($n, 0, ',', '.'))
    <div class="nq-pos">
        @if ($outlets->isEmpty())
            <x-nq.empty-state judul="Belum ada outlet aktif">Tambahkan outlet koperasi atau laundry terlebih dahulu.</x-nq.empty-state>
        @else
            <div class="nq-pos-shift" data-nq-tur="kasir-shift">
                @if ($shift)
                    <x-nq.status jenis="ok">Shift terbuka</x-nq.status>
                    <span><span class="nq-kode">{{ $shift->nomor }}</span> · {{ $shift->kasir?->name ?? '—' }} · sejak {{ $shift->dibuka_at->format('d/m H.i') }} · modal <span class="nq-angka">{{ $rp($shift->modal_awal) }}</span></span>
                @else
                    <x-nq.status jenis="netral">Belum ada shift</x-nq.status>
                    <span>Penjualan tunai belum tercatat di laci siapa pun.</span>
                @endif
            </div>
            <div class="nq-pos-utama">
                <section class="nq-pos-kiri">
                    <div class="nq-pos-atas">
                        <label class="nq-pos-outlet"><span>Outlet</span>
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="outletId">
                                    @foreach ($outlets as $o)<option value="{{ $o->id }}">{{ $o->nama }} ({{ $o->tipe === 'barang' ? 'barang' : 'jasa' }})</option>@endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                        <form wire:submit="pindai" class="nq-pos-pindai" data-nq-tur="kasir-pindai">
                            <label for="nq-pos-kode"><span>Pindai barcode barang, kartu, NIS, atau NIY</span></label>
                            <div>
                                <input id="nq-pos-kode" type="text" wire:model="kode" autocomplete="off" autofocus inputmode="text"
                                       placeholder="Pindai di sini…" class="nq-pos-input" />
                                <button type="submit" class="nq-pos-tombol nq-pos-tombol-primer">Cari</button>
                                <button type="button" wire:click="pindai(true)" class="nq-pos-tombol" title="Cari kode ini hanya sebagai kartu {{ istilah('santri') }} atau pegawai">Kartu</button>
                            </div>
                        </form>
                    </div>

                    <div class="nq-pos-grid" data-nq-tur="kasir-produk" role="list" aria-label="Daftar produk">
                        @forelse ($produk as $p)
                            @php($habis = $outlet?->tipe === 'barang' && $p->stok <= ($this->keranjang[$p->id] ?? 0))
                            <button type="button" role="listitem" wire:key="p-{{ $p->id }}" wire:click="tambah({{ $p->id }})" class="nq-pos-produk" @disabled($habis)>
                                <span class="nq-pos-produk-nama">{{ $p->nama }}</span>
                                <span class="nq-angka nq-pos-produk-harga">{{ $rp($p->harga_jual) }}</span>
                                @if ($outlet?->tipe === 'barang')
                                    <span class="nq-pos-produk-stok">{{ $habis ? '✕ Stok habis' : 'Stok ' . $p->stok }}</span>
                                @endif
                            </button>
                        @empty
                            <x-nq.empty-state judul="Belum ada produk">Tambahkan produk untuk outlet ini.</x-nq.empty-state>
                        @endforelse
                    </div>
                </section>

                <aside class="nq-pos-kanan" aria-live="polite">
                    <div class="nq-pos-santri" data-nq-tur="kasir-santri">
                        @if ($santri)
                            <div class="nq-pos-identitas">
                                @if ($fotoUrl)
                                    <img src="{{ $fotoUrl }}" alt="Pas foto {{ $santri['nama'] }}" class="nq-pos-foto" width="72" height="96">
                                @else
                                    <span class="nq-pos-foto nq-pos-inisial" aria-hidden="true">{{ mb_strtoupper(mb_substr($santri['nama'], 0, 1)) }}</span>
                                @endif
                                <div>
                                    <strong class="nq-pos-santri-judul">{{ $santri['nama'] }}</strong>
                                    @if ($santri['nis'])<span class="nq-kode">{{ $santri['nis'] }}</span>@endif
                                    @if ($santri['rombel'] !== '')<span class="nq-pos-rombel">{{ $santri['rombel'] }}</span>@endif
                                </div>
                            </div>
                            <dl class="nq-pos-santri-angka">
                                <div><dt>Saldo</dt><dd class="nq-angka">{{ $rp($santri['saldo']) }}</dd></div>
                                <div><dt>Sisa batas hari ini</dt><dd class="nq-angka">{{ $santri['sisa_batas'] === null ? 'Tanpa batas' : $rp($santri['sisa_batas']) }}</dd></div>
                            </dl>
                            <button type="button" wire:click="lepasSantri" class="nq-pos-tautan">Lepas kartu</button>
                        @elseif ($pegawai)
                            <div class="nq-pos-identitas">
                                <span class="nq-pos-foto nq-pos-inisial" aria-hidden="true">{{ mb_strtoupper(mb_substr($pegawai['nama'], 0, 1)) }}</span>
                                <div>
                                    <strong class="nq-pos-santri-judul">{{ $pegawai['nama'] }}</strong>
                                    @if ($pegawai['niy'])<span class="nq-kode">{{ $pegawai['niy'] }}</span>@endif
                                    <span class="nq-pos-rombel">Pegawai</span>
                                </div>
                            </div>
                            <dl class="nq-pos-santri-angka"><div><dt>Saldo pegawai</dt><dd class="nq-angka">{{ $rp($pegawai['saldo']) }}</dd></div></dl>
                            <button type="button" wire:click="lepasSantri" class="nq-pos-tautan">Lepas kartu</button>
                        @else
                            <p class="nq-pos-santri-kosong">Belum ada kartu dipindai. Transaksi tunai tetap bisa.</p>
                        @endif
                    </div>

                    <ul class="nq-pos-keranjang">
                        @forelse ($isi as $i)
                            <li wire:key="k-{{ $i['id'] }}">
                                <span class="nq-pos-k-nama">{{ $i['nama'] }}<small class="nq-angka">{{ $rp($i['harga']) }}</small></span>
                                <span class="nq-pos-k-qty">
                                    <button type="button" wire:click="kurang({{ $i['id'] }})" class="nq-pos-tombol" aria-label="Kurangi {{ $i['nama'] }}">−</button>
                                    <span class="nq-angka">{{ $i['qty'] }}</span>
                                    <button type="button" wire:click="tambah({{ $i['id'] }})" class="nq-pos-tombol" aria-label="Tambah {{ $i['nama'] }}">+</button>
                                </span>
                                <span class="nq-angka nq-pos-k-sub">{{ $rp($i['subtotal']) }}</span>
                            </li>
                        @empty
                            <li class="nq-pos-keranjang-kosong">Keranjang kosong.</li>
                        @endforelse
                    </ul>

                    <div class="nq-pos-total"><span>Total</span><strong class="nq-angka">{{ $rp($total) }}</strong></div>

                    <div class="nq-pos-metode" role="radiogroup" aria-label="Metode bayar">
                        <label @class(['nq-pos-pilih', 'is-aktif' => $metode !== 'tunai'])>
                            <input type="radio" wire:model.live="metode" value="{{ $pegawai ? 'saldo_pegawai' : 'saldo' }}" @disabled(! $santri && ! $pegawai)> {{ $pegawai ? 'Saldo pegawai' : 'Saldo' }}
                        </label>
                        <label @class(['nq-pos-pilih', 'is-aktif' => $metode === 'tunai'])>
                            <input type="radio" wire:model.live="metode" value="tunai"> Tunai
                        </label>
                    </div>

                    @if ($metode !== 'tunai' && ($santri['pin'] ?? $pegawai['pin'] ?? null) === 'aktif')
                        <label class="nq-pos-uang"><span>PIN belanja (6 digit)</span>
                            <input type="password" wire:model="pin" wire:keydown.enter.prevent="bayar" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="off"
                                   class="nq-pos-input nq-pos-pin" />
                        </label>
                    @endif

                    @if ($metode === 'tunai')
                        <label class="nq-pos-uang"><span>Uang diterima</span>
                            <input type="number" min="0" step="500" wire:model.live.debounce.300ms="uangDiterima" class="nq-pos-input nq-angka" inputmode="numeric" />
                        </label>
                        @if ($kembalian !== null)
                            <p class="nq-pos-kembali">{!! $kembalian < 0 ? '<span class="nq-pos-kurang">✕ Kurang</span> ' . e($rp(abs($kembalian))) : 'Kembalian <strong class="nq-angka">' . e($rp($kembalian)) . '</strong>' !!}</p>
                        @endif
                    @endif

                    @if ($peringatan)
                        <x-nq.status jenis="danger">{{ $peringatan }}</x-nq.status>
                    @endif

                    <div class="nq-pos-aksi" data-nq-tur="kasir-bayar">
                        <button type="button" wire:click="kosongkan" class="nq-pos-tombol">Batal</button>
                        <button type="button" wire:click="bayar" wire:loading.attr="disabled" class="nq-pos-tombol nq-pos-tombol-primer nq-pos-bayar"
                                @disabled($isi->isEmpty() || $peringatan || ($metode === 'saldo' && ! $santri) || ($metode === 'saldo_pegawai' && ! $pegawai))>
                            <span wire:loading.remove wire:target="bayar">Bayar {{ $rp($total) }}</span>
                            <span wire:loading wire:target="bayar">Memproses…</span>
                        </button>
                    </div>

                    @if ($struk)
                        <a href="{{ route('filament.admin.koperasi.struk', ['penjualan' => $struk['id']]) }}" target="_blank" rel="noopener" class="nq-pos-tombol nq-pos-struk">Cetak struk {{ $struk['nomor'] }}</a>
                    @endif
                </aside>
            </div>

            <x-filament::section heading="Rekap hari ini per outlet" collapsible>
                @if ($rekap->isEmpty())
                    <p class="nq-pos-santri-kosong">Belum ada transaksi hari ini.</p>
                @else
                    <table class="nq-pb-tabel">
                        <thead><tr><th>Outlet</th><th class="nq-pb-num">Transaksi</th><th class="nq-pb-num">Saldo</th><th class="nq-pb-num">Saldo pegawai</th><th class="nq-pb-num">Tunai</th><th class="nq-pb-num">Jumlah</th></tr></thead>
                        <tbody>
                            @foreach ($rekap as $r)
                                <tr><td>{{ $r['outlet'] }}</td><td class="nq-pb-num">{{ $r['n'] }}</td><td class="nq-pb-num">{{ $rp($r['saldo']) }}</td><td class="nq-pb-num">{{ $rp($r['pegawai']) }}</td>
                                    <td class="nq-pb-num">{{ $rp($r['tunai']) }}</td><td class="nq-pb-num"><strong>{{ $rp($r['saldo'] + $r['pegawai'] + $r['tunai']) }}</strong></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
