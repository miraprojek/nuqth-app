<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section description="Angka IQ dan PDF psikolog hanya untuk BK, psikolog, dan pimpinan. Setiap pembukaan tercatat di audit. Wali kelas hanya menerima ringkasan kalimat dari BK.">
            <div class="nq-akd-filter"><label class="nq-akd-label"><span>Cari nama atau NIS</span><x-filament::input.wrapper><x-filament::input type="search" wire:model.live.debounce.400ms="cari" /></x-filament::input.wrapper></label></div>
        </x-filament::section>
        @if ($laporanImpor !== [])
            <x-filament::section heading="Laporan impor" collapsible>
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th class="nq-akd-num">Baris</th><th>NIS</th><th>Status</th><th>Keterangan</th></tr></thead>
                    <tbody>@foreach ($laporanImpor as $b)<tr><td class="nq-akd-num">{{ $b['baris'] }}</td><td>{{ $b['nis'] }}</td><td><x-nq.status :jenis="$b['status'] === 'valid' ? 'ok' : 'danger'">{{ ucfirst($b['status']) }}</x-nq.status></td><td>{{ $b['pesan'] }}</td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @endif
        <x-filament::section heading="Daftar hasil" data-nq-tur="potensi-iq">
            @if ($daftar->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada hasil">Tekan Input hasil setelah persetujuan {{ mb_strtolower(istilah('wali')) }} untuk IQ dicatat.</x-nq.empty-state>
            @else
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>Nama</th><th>Tanggal & alat</th><th>Psikolog</th><th>Status</th><th>Ringkasan untuk wali kelas</th><th>Tindakan</th></tr></thead>
                    <tbody>@foreach ($daftar as $x)
                        <tr wire:key="iq-{{ $x->id }}"><td>{{ $x->santri->nama }}<br><span class="nq-pot-redup">{{ $x->santri->nis }} · {{ $x->santri->kelas?->nama ?? '–' }}</span></td>
                            <td>{{ $x->tanggal_tes->translatedFormat('j F Y') }}<br><span class="nq-pot-redup">{{ $x->alat_tes }}</span></td><td>{{ $x->psikolog_nama }}<br><span class="nq-pot-redup">{{ $x->lembaga }}</span></td>
                            <td>@if ($x->diverifikasi_at)<x-nq.status jenis="ok">Terverifikasi</x-nq.status>@else<x-nq.status jenis="warn">Menunggu BK</x-nq.status>@endif</td><td>{{ $x->ringkasan_untuk_wali_kelas ?? '–' }}</td>
                            <td><div class="nq-pot-aksi">{{ ($this->lihatAction)(['iq' => $x->id]) }} <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-arrow-down-tray" :href="route('filament.admin.potensi.iq', $x->id)" target="_blank">PDF asli</x-filament::button> @if ($this->verifikasiAction->isVisible()){{ ($this->verifikasiAction)(['iq' => $x->id, 'ulang' => $x->diverifikasi_at !== null]) }}@endif</div></td></tr>
                    @endforeach</tbody>
                </table></div>
                {{ $daftar->links() }}
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
