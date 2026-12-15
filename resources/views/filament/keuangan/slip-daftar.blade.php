@php($rp = fn (int $n): string => 'Rp' . number_format($n, 0, ',', '.'))
<div class="nq-pb-tabel-wadah">
    @if ($slip->isEmpty())
        <x-nq.empty-state judul="Belum ada slip">Tidak ada pegawai aktif dengan komponen gaji atau jam mengajar pada periode ini.</x-nq.empty-state>
    @else
        <table class="nq-pb-tabel">
            <thead><tr><th>Pegawai</th><th class="nq-pb-num">Jam</th><th class="nq-pb-num">Bruto</th><th class="nq-pb-num">Potongan</th><th class="nq-pb-num">Neto</th><th></th></tr></thead>
            <tbody>
                @foreach ($slip as $s)
                    <tr>
                        <td>{{ $s->pegawai?->nama() }}<span class="nq-pb-sub nq-kode">{{ $s->nomor }}</span></td>
                        <td class="nq-pb-num nq-angka">{{ $s->jam_mengajar }}</td>
                        <td class="nq-pb-num nq-angka">{{ $rp($s->bruto) }}</td>
                        <td class="nq-pb-num nq-angka">{{ $rp($s->potongan) }}</td>
                        <td class="nq-pb-num nq-angka"><strong>{{ $rp($s->neto) }}</strong></td>
                        <td class="nq-pb-num">
                            @if ($bisaUnduh)
                                <x-filament::link :href="route('filament.admin.keuangan.slip-gaji', $s->id)" target="_blank" icon="heroicon-o-arrow-down-tray">PDF</x-filament::link>
                            @else
                                <span class="nq-pb-sub">Draf</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
