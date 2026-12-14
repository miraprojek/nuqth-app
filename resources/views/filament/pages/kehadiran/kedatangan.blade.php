<x-filament-panels::page>

    <div class="nq">
        @if ($daftarLibur->isEmpty())
            <x-nq.empty-state ikon="kalender" judul="Belum ada libur pulang">Libur pulang (≥ 3 hari) di kalender akademik dalam 120 hari terakhir akan muncul di sini.</x-nq.empty-state>
        @else
            <div class="nq-alat" style="flex-wrap:wrap">
                <select class="nq-input" wire:model.live="liburId" style="flex:1 1 14rem">
                    @foreach ($daftarLibur as $l)
                        <option value="{{ $l->id }}">{{ $l->judul }} ({{ $l->tanggal_mulai->format('d/m') }}–{{ $l->tanggal_selesai->format('d/m/Y') }})</option>
                    @endforeach
                </select>
                <select class="nq-input" wire:model.live="kelasId" style="flex:1 1 10rem">
                    <option value="">Semua kelas</option>
                    @foreach ($kelas as $id => $nama)
                        <option value="{{ $id }}">{{ $nama }}</option>
                    @endforeach
                </select>
            </div>

            @if ($libur && $rekap)
                <p class="nq-redup" style="margin:.5rem 0">Batas datang: {{ $batas->translatedFormat('l, j F Y H.i') }}. Lewat dari itu dihitung terlambat.</p>

                <div class="nq-pilih" style="margin-bottom:.75rem">
                    @foreach (['belum' => ['Belum', $rekap['belum']], 'terlambat' => ['Terlambat', $rekap['terlambat']], 'datang' => ['Sudah datang', $rekap['datang'] + $rekap['terlambat']], 'semua' => ['Semua', count($rekap['baris'])]] as $k => [$label, $n])
                        <button type="button" wire:click="$set('tampil', '{{ $k }}')" class="{{ $tampil === $k ? 'aktif-hadir' : '' }}">{{ $label }} <strong>{{ $n }}</strong></button>
                    @endforeach
                </div>

                <input type="search" class="nq-input" wire:model.live.debounce.300ms="cari" placeholder="Cari nama / NIS…" style="margin-bottom:.75rem">

                <div class="nq-daftar" style="gap:.5rem">
                    @forelse ($baris as $b)
                        @php($k = $b['kedatangan'])
                        <div class="nq-baris" wire:key="kd-{{ $b['santri']->id }}">
                            <div class="nq-baris-atas">
                                <div>
                                    <div class="nq-nama">{{ $b['santri']->nama }}</div>
                                    <div class="nq-redup" style="font-size:.75rem">{{ $b['santri']->nis }} · {{ $b['santri']->kelas?->nama ?? '—' }}</div>
                                </div>
                                @if ($k)
                                    <span class="nq-lencana {{ $k->terlambat ? 'nq-l-kuning' : 'nq-l-hijau' }}" title="{{ $k->metode->getLabel() }}">
                                        {{ $k->terlambat ? 'Terlambat' : 'Datang' }} {{ $k->waktu_datang->format('d/m H.i') }}
                                    </span>
                                @elseif ($bolehCatat)
                                    <button type="button" class="nq-tombol nq-tombol-utama" wire:click="catat({{ $b['santri']->id }})" wire:loading.attr="disabled" style="padding:.35rem .8rem">Datang</button>
                                @else
                                    <span class="nq-lencana nq-l-abu">Belum</span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <x-nq.empty-state>Tidak ada {{ mb_strtolower(istilah('santri')) }} yang cocok dengan saringan ini.</x-nq.empty-state>
                    @endforelse
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
