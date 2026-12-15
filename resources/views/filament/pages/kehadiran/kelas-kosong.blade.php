<x-filament-panels::page>

    <div class="nq">
        <div class="nq-alat" style="align-items:center">
            <input type="date" class="nq-input" style="width:auto" wire:model.live="tanggal" aria-label="Tanggal">
            <x-filament::input.wrapper style="min-width:12rem">
                <x-filament::input.select wire:model.live="unit" aria-label="Unit">
                    <option value="">Semua unit</option>
                    @foreach ($pilihanUnit as $id => $nama)
                        <option value="{{ $id }}">{{ $nama }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <label style="display:inline-flex; gap:.4rem; align-items:center; font-size:.9rem">
                <input type="checkbox" wire:model.live="hanyaKosong"> Hanya kelas kosong
            </label>
            <span class="nq-lencana nq-angka {{ $jumlahKosong > 0 ? 'nq-l-merah' : 'nq-l-hijau' }}">{{ $jumlahKosong }} kosong dari {{ $jumlahSesi }} sesi</span>
        </div>

        @if ($libur)
            <x-nq.empty-state ikon="kalender">{{ $libur }}</x-nq.empty-state>
        @endif

        <div class="nq-daftar" style="gap:.5rem">
            @forelse ($sesi as $s)
                @php $j = $s['jadwal']; @endphp
                <div class="nq-baris" wire:key="sesi-{{ $j->id }}">
                    <div class="nq-kartu-atas" style="align-items:center; flex-wrap:wrap">
                        <div style="display:flex; gap:.75rem; align-items:center; min-width:0">
                            <span class="nq-jam">{{ substr($j->jamPelajaran->mulai, 0, 5) }}</span>
                            <div style="min-width:0">
                                <div class="nq-nama">{{ $j->kelas->nama }} · {{ $j->mapelKelas->mapel->nama }}</div>
                                <div class="nq-redup">
                                    {{ $j->kelas->unit->kode }} · {{ $j->mapelKelas->pengampu?->nama() ?? '—' }}
                                    @if ($s['pengganti'])
                                        → <strong>{{ $s['pengganti']->pengganti?->nama() }}</strong> <span class="nq-lencana nq-l-biru">pengganti</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div style="display:flex; gap:.5rem; align-items:center">
                            @switch($s['status'])
                                @case('kosong') <span class="nq-lencana nq-l-merah">Kosong</span> @break
                                @case('terisi') <span class="nq-lencana nq-l-hijau">Terisi</span> @break
                                @default <span class="nq-lencana nq-l-abu">Belum mulai</span>
                            @endswitch
                            @if ($s['status'] !== 'terisi')
                                {{ ($this->penggantiAction)(['jadwal' => $j->id, 'ada' => $s['pengganti'] !== null]) }}
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                @unless ($libur)
                    <x-nq.empty-state ikon="kalender">Tidak ada sesi terjadwal pada tanggal ini (atau hari tidak efektif).</x-nq.empty-state>
                @endunless
            @endforelse
        </div>
    </div>

</x-filament-panels::page>
