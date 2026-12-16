<x-filament-panels::page>
    <div class="nq-pb">
        <x-filament::section>
            <div class="nq-pb-filter">
                <label class="nq-pb-label"><span>Kamar</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="kamarId">
                            <option value="">— pilih kamar —</option>
                            @foreach ($kamarPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-pb-label nq-pb-label-kecil"><span>Tanggal</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" wire:model.live="tanggal" max="{{ today()->toDateString() }}" />
                    </x-filament::input.wrapper>
                </label>
            </div>
            <div class="nq-pb-chip" role="radiogroup" aria-label="Sesi">
                @foreach ($sesiPilihan as $s)
                    <button type="button" role="radio" wire:click="$set('sesi', '{{ $s->value }}')" @class(['nq-pb-chip-btn', 'nq-aktif' => $sesi === $s->value]) aria-checked="{{ $sesi === $s->value ? 'true' : 'false' }}">{{ $s->getLabel() }}</button>
                @endforeach
            </div>
        </x-filament::section>

        @if ($kamarId === null)
            <x-nq.empty-state ikon="orang" judul="Pilih kamar">Penghuni kamar akan tampil dengan status bawaan hadir.</x-nq.empty-state>
        @elseif ($penghuni->isEmpty())
            <x-nq.empty-state ikon="orang" judul="Kamar belum berpenghuni">Tempatkan {{ mb_strtolower(istilah('santri')) }} di menu Asrama terlebih dahulu.</x-nq.empty-state>
        @else
            @php
                $nTotal = max(1, $penghuni->count());
                $nHadir = (int) ($rekap['hadir'] ?? 0);
                $nAlpa = (int) ($rekap['alpa'] ?? 0);
                $nLain = max(0, $penghuni->count() - $nHadir - $nAlpa);
            @endphp
            {{-- Ringkasan sesi (UI v2 Sesi B): dihitung dari $rekap yang sudah ada, tanpa query baru. --}}
            <x-nq.ringkas-angka label="Kehadiran sesi ini" :nilai="$nHadir.'/'.$penghuni->count()" ket="Hadir dari seluruh penghuni kamar">
                <div class="nq-progres-tumpuk" role="img" aria-label="Hadir {{ $nHadir }}, izin atau sakit {{ $nLain }}, alpa {{ $nAlpa }}">
                    <span class="nq-progres-ok" style="width: {{ round($nHadir / $nTotal * 100, 1) }}%"></span>
                    <span class="nq-progres-netral" style="width: {{ round($nLain / $nTotal * 100, 1) }}%"></span>
                    <span class="nq-progres-danger" style="width: {{ round($nAlpa / $nTotal * 100, 1) }}%"></span>
                </div>
            </x-nq.ringkas-angka>
            <div class="nq-pb-bilah">
                <div class="nq-pb-chip">
                    @if ($sudahTercatat)<x-nq.status jenis="ok">Sudah tercatat — simpan ulang untuk mengubah</x-nq.status>@else<x-nq.status jenis="warn">Belum dicatat</x-nq.status>@endif
                    <x-nq.status jenis="ok">Hadir <span class="nq-angka">{{ $rekap['hadir'] ?? 0 }}</span></x-nq.status>
                    <x-nq.status jenis="danger">Alpa <span class="nq-angka">{{ $rekap['alpa'] ?? 0 }}</span></x-nq.status>
                </div>
                <x-filament::button size="sm" color="gray" wire:click="semuaHadir" icon="heroicon-o-check-badge">Tandai semua hadir</x-filament::button>
            </div>
            <ul class="nq-pb-daftar">
                @foreach ($penghuni as $p)
                    @php $sid = $p->santri_id; @endphp
                    <li class="nq-pb-item" wire:key="pa-{{ $sid }}" data-status="{{ $status[$sid] ?? 'hadir' }}">
                        <div class="nq-pb-item-nama">{{ $p->santri->nama }} <span class="nq-kode nq-pb-sub">{{ $p->santri->nis }}</span></div>
                        <div class="nq-pb-segmen" role="radiogroup" aria-label="Status {{ $p->santri->nama }}">
                            @foreach ($statusPilihan as $st)
                                <button type="button" role="radio" wire:click="$set('status.{{ $sid }}', '{{ $st->value }}')"
                                    @class(['nq-pb-segmen-btn', 'nq-st-'.$st->value, 'nq-aktif' => ($status[$sid] ?? 'hadir') === $st->value])
                                    aria-checked="{{ ($status[$sid] ?? 'hadir') === $st->value ? 'true' : 'false' }}">{{ $st->getLabel() }}</button>
                            @endforeach
                        </div>
                        @if (($status[$sid] ?? 'hadir') !== 'hadir')
                            <input type="text" class="nq-pb-input nq-pb-ket" wire:model.blur="keterangan.{{ $sid }}" placeholder="Keterangan (opsional)" maxlength="150" aria-label="Keterangan {{ $p->santri->nama }}">
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="nq-pb-simpan">
                <span class="nq-pb-sub">{{ mb_strtolower(istilah('santri')) }} berizin pulang/sakit yang ditandai alpa akan disesuaikan otomatis.</span>
                <x-filament::button wire:click="simpan" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="simpan">Simpan presensi</x-filament::button>
            </div>
        @endif
    </div>
</x-filament-panels::page>
