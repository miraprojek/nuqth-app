<x-filament-panels::page>
    <div class="nq-ku">
        <x-filament::section>
            <div class="nq-ku-filter">
                <label><span>Tahun buku</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="tahun">
                            @foreach ($tahunPilihan as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>
        </x-filament::section>

        <div class="nq-pb-tabel-wadah">
            <table class="nq-pb-tabel">
                <thead><tr><th>Periode</th><th class="nq-pb-num">Jurnal</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($baris as $b)
                        <tr wire:key="tb-{{ $tahun }}-{{ $b['bulan'] }}">
                            <td><strong>{{ $b['label'] }}</strong>@if ($b['info'])<span class="nq-pb-sub">{{ $b['info'] }}</span>@endif</td>
                            <td class="nq-pb-num">{{ number_format($b['jurnal'], 0, ',', '.') }}</td>
                            <td>
                                @if ($b['ditutup'])
                                    <x-nq.status jenis="ok">✓ Ditutup</x-nq.status>
                                @elseif ($b['menunggu'])
                                    <x-nq.status jenis="warn">! Menunggu persetujuan</x-nq.status>
                                @elseif ($b['berjalan'])
                                    <x-nq.status jenis="info">Berjalan</x-nq.status>
                                @else
                                    <x-nq.status jenis="netral">Terbuka</x-nq.status>
                                @endif
                            </td>
                            <td class="nq-pb-num">
                                @if (! $b['ditutup'] && ! $b['menunggu'] && ! $b['berjalan'])
                                    {{ ($this->ajukanAction)(['tahun' => $tahun, 'bulan' => $b['bulan']]) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
