<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section description="EQ, SQ, tes penalaran, dan hasil IQ hanya bisa diisi setelah {{ mb_strtolower(istilah('wali')) }} menyetujui. Kecerdasan majemuk tidak memerlukannya.">
            <div class="nq-akd-filter">
                <label class="nq-akd-label"><span>Cari nama atau NIS</span><x-filament::input.wrapper><x-filament::input type="search" wire:model.live.debounce.400ms="cari" /></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Kelas</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="kelas"><option value="">Semua</option>@foreach ($pilihanKelas as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Status</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="saring"><option value="">Semua</option><option value="sudah">Sudah ada persetujuan</option><option value="belum">Belum ada</option></x-filament::input.select></x-filament::input.wrapper></label>
            </div>
        </x-filament::section>
        <x-filament::section heading="Daftar persetujuan" data-nq-tur="potensi-persetujuan">
            @if ($santri->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Tidak ada data">Ubah pencarian atau saringan.</x-nq.empty-state>
            @else
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>Nama</th><th>Kelas</th><th>Disetujui untuk</th><th>Cara</th><th>Tindakan</th></tr></thead>
                    <tbody>@foreach ($santri as $s)
                        @php($p = $izin[$s->id])
                        <tr wire:key="p-{{ $s->id }}"><td>{{ $s->nama }}<br><span class="nq-pot-redup nq-angka">{{ $s->nis }}</span></td><td>{{ $s->kelas?->nama ?? '–' }}</td>
                            <td>@forelse ($p->cakupan ?? [] as $c)<x-nq.status jenis="ok">{{ ['EQ' => 'EQ', 'SQ' => 'SQ', 'IQ' => 'IQ psikolog', 'PENALARAN' => 'Penalaran'][$c] ?? $c }}</x-nq.status> @empty<x-nq.status jenis="netral">Belum ada</x-nq.status>@endforelse</td>
                            <td>@if ($p){{ $p->cara->getLabel() }}<br><span class="nq-pot-redup">{{ $p->disetujui_at?->translatedFormat('j F Y') }}</span>@else – @endif</td>
                            <td><div class="nq-pot-aksi">{{ ($this->catatAction)(['santri' => $s->id]) }} @if ($p){{ ($this->cabutAction)(['santri' => $s->id]) }}@endif
                                @if (\App\Filament\Support\Aksi::bisa('potensi_bk.data_ekspor'))<x-filament::link size="sm" :href="route('filament.admin.potensi.data', $s->id)" target="_blank">Ekspor data</x-filament::link>@endif
                                @if ($this->hapusAction->isVisible()){{ ($this->hapusAction)(['santri' => $s->id]) }}@endif</div></td></tr>
                    @endforeach</tbody>
                </table></div>
                {{ $santri->links() }}
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
