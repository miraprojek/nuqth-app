{{-- Kenaikan kelas — UI v2 Sesi B (§15A.5): filter kapsul, ringkasan pratinjau <x-nq.ringkas-angka>, tabel bento yang
     menjadi kartu bertumpuk di HP. Properti/aksi Livewire (kelasAsal, tanggal, items.*) tidak berubah. --}}
<x-filament-panels::page>
    <div class="nq-op nq-kenaikan">
        <section class="nq-op-kartu" aria-label="Kelas asal & tanggal">
            <div class="nq-op-filter">
                <div class="nq-op-field nq-op-field-lebar">
                    <label for="kelas-asal">Kelas asal</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="kelas-asal" wire:model.live="kelasAsal">
                            <option value="">— pilih kelas —</option>
                            @foreach ($pilihanAsal as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="nq-op-field">
                    <label for="tanggal">Tanggal efektif</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" id="tanggal" wire:model.live="tanggal" />
                    </x-filament::input.wrapper>
                </div>
                @if ($asalTerpilih)
                    <label class="nq-op-centang">
                        <x-filament::input.checkbox wire:model.live="duaJalur" />
                        <span>Proses juga rombel {{ $asalTerpilih->tipe_rombel === \App\Enums\TipeRombel::Formal ? 'Pondok / TMI' : 'Formal' }}</span>
                    </label>
                @endif
            </div>
            @if ($asalTerpilih && $tujuan === [])
                <div class="nq-op-pesan">
                    <x-nq.status jenis="warn" class="nq-l-lebar">Belum ada kelas di tahun ajaran berikutnya untuk unit ini. Buat tahun ajaran & kelas tujuan terlebih dahulu (kecuali semua {{ mb_strtolower(istilah('santri')) }} lulus).</x-nq.status>
                </div>
            @endif
        </section>

        @if ($galat !== [])
            <section class="nq-op-kartu" aria-labelledby="judul-galat">
                <h2 id="judul-galat" class="nq-op-judul">Belum dapat diproses</h2>
                <ul class="nq-op-daftar-galat" style="margin-top: .75rem">
                    @foreach ($galat as $g)
                        <li><x-nq.status jenis="danger">{{ $g }}</x-nq.status></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($pratinjau)
            @php $r = $pratinjau['ringkasan']; $total = max(1, $r['naik'] + $r['tinggal'] + $r['lulus']); @endphp
            <x-nq.ringkas-angka
                :label="$pratinjau['dry_run'] ? 'Pratinjau (belum disimpan)' : 'Selesai diproses'"
                :nilai="$r['naik'] + $r['tinggal'] + $r['lulus']"
                :ket="istilah('santri').' diproses dari '.($asalTerpilih?->nama ?? 'kelas asal')">
                <div class="nq-progres-tumpuk" role="img" aria-label="Naik {{ $r['naik'] }}, tinggal {{ $r['tinggal'] }}, lulus {{ $r['lulus'] }}">
                    <span class="nq-progres-ok" style="width: {{ round($r['naik'] / $total * 100, 1) }}%"></span>
                    <span class="nq-progres-warn" style="width: {{ round($r['tinggal'] / $total * 100, 1) }}%"></span>
                    <span class="nq-progres-netral" style="width: {{ round($r['lulus'] / $total * 100, 1) }}%"></span>
                </div>
                <dl class="nq-ringkas-ikhtisar">
                    <div><dt>✓ Naik</dt><dd class="nq-angka">{{ $r['naik'] }}</dd></div>
                    <div><dt>▲ Tinggal</dt><dd class="nq-angka">{{ $r['tinggal'] }}</dd></div>
                    <div><dt>○ Lulus</dt><dd class="nq-angka">{{ $r['lulus'] }}</dd></div>
                    @if ($pratinjau['per_tujuan'] !== [])
                        <div><dt>Kelas tujuan</dt><dd>@foreach ($pratinjau['per_tujuan'] as $nama => $jumlah){{ $nama }} (<span class="nq-angka">{{ $jumlah }}</span>)@if (! $loop->last), @endif @endforeach</dd></div>
                    @endif
                </dl>
            </x-nq.ringkas-angka>
        @endif

        @if ($santri->isNotEmpty())
            <section class="nq-op-kartu nq-op-kartu-flush" aria-labelledby="judul-santri">
                <header class="nq-op-kartu-kepala">
                    <h2 id="judul-santri">{{ istilah('santri') }} {{ $asalTerpilih?->nama }}</h2>
                    <span class="nq-op-redup"><span class="nq-angka">{{ $santri->count() }}</span> orang</span>
                </header>
                <div class="nq-op-gulir">
                    <table class="nq-op-tabel nq-op-tumpuk">
                        <thead>
                            <tr>
                                <th scope="col">NIS</th>
                                <th scope="col">Nama</th>
                                <th scope="col" style="width: 11rem">Aksi</th>
                                <th scope="col" style="width: 17rem">Kelas tujuan</th>
                                @if ($duaJalur)
                                    <th scope="col" style="width: 19rem">Rombel jalur lain</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($santri as $s)
                                <tr wire:key="santri-{{ $s->id }}">
                                    <td class="nq-kode nq-op-redup">{{ $s->nis }}</td>
                                    <td><strong>{{ $s->nama }}</strong></td>
                                    <td data-label="Aksi">
                                        <x-filament::input.wrapper>
                                            <x-filament::input.select wire:model.live="items.{{ $s->id }}.aksi" aria-label="Aksi {{ $s->nama }}">
                                                <option value="naik">Naik</option>
                                                <option value="tinggal">Tinggal</option>
                                                <option value="lulus">Lulus</option>
                                            </x-filament::input.select>
                                        </x-filament::input.wrapper>
                                    </td>
                                    <td data-label="Kelas tujuan">
                                        @if (($items[$s->id]['aksi'] ?? 'naik') !== 'lulus')
                                            <x-filament::input.wrapper>
                                                <x-filament::input.select wire:model.live="items.{{ $s->id }}.kelas_tujuan_id" aria-label="Kelas tujuan {{ $s->nama }}">
                                                    <option value="">— pilih —</option>
                                                    @foreach ($tujuan as $id => $label)
                                                        <option value="{{ $id }}">{{ $label }}</option>
                                                    @endforeach
                                                </x-filament::input.select>
                                            </x-filament::input.wrapper>
                                        @else
                                            <span class="nq-op-kosong">—</span>
                                        @endif
                                    </td>
                                    @if ($duaJalur)
                                        <td data-label="Rombel jalur lain">
                                            @if ($lain = $itemsLain[$s->id] ?? null)
                                                @php($asalLain = $kelasLain[$lain['kelas_asal_id']])
                                                <div class="nq-op-redup" style="margin-bottom: .375rem">{{ $asalLain->tipe_rombel->getLabel() }} · <strong>{{ $asalLain->nama }}</strong></div>
                                                <div class="nq-op-dua">
                                                    <x-filament::input.wrapper>
                                                        <x-filament::input.select wire:model.live="itemsLain.{{ $s->id }}.aksi" aria-label="Aksi {{ $s->nama }} di {{ $asalLain->nama }}">
                                                            <option value="naik">Naik</option>
                                                            <option value="tinggal">Tinggal</option>
                                                            <option value="lulus">Lulus</option>
                                                        </x-filament::input.select>
                                                    </x-filament::input.wrapper>
                                                    @if ($lain['aksi'] !== 'lulus')
                                                        <x-filament::input.wrapper>
                                                            <x-filament::input.select wire:model.live="itemsLain.{{ $s->id }}.kelas_tujuan_id" aria-label="Kelas tujuan {{ $s->nama }} dari {{ $asalLain->nama }}">
                                                                <option value="">— pilih —</option>
                                                                @foreach ($tujuanLain[$asalLain->id] ?? [] as $id => $label)
                                                                    <option value="{{ $id }}">{{ $label }}</option>
                                                                @endforeach
                                                            </x-filament::input.select>
                                                        </x-filament::input.wrapper>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="nq-op-redup">Tidak punya rombel jalur lain</span>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @elseif ($asalTerpilih)
            <x-nq.empty-state ikon="orang" judul="Kelas kosong">Tidak ada {{ mb_strtolower(istilah('santri')) }} aktif di kelas ini.</x-nq.empty-state>
        @endif
    </div>
</x-filament-panels::page>
