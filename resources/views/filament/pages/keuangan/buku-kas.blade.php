@php($rp = fn (int $n): string => ($n < 0 ? '−' : '') . 'Rp' . number_format(abs($n), 0, ',', '.'))
<x-filament-panels::page>
    <div class="nq-ku">
        <x-filament::section>
            <div class="nq-ku-filter">
                <label><span>Akun kas/bank</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="akunId">
                            @foreach ($akunPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label><span>Dari</span>
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="dari" /></x-filament::input.wrapper>
                </label>
                <label><span>Sampai</span>
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="sampai" /></x-filament::input.wrapper>
                </label>
                <label><span>Unit</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="unitId">
                            <option value="">Konsolidasi yayasan</option>
                            @foreach ($unitPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>
        </x-filament::section>

        <div class="nq-lap" wire:loading.class="opacity-60">
            @if (! $valid)
                <x-nq.status jenis="warn">! Rentang tanggal tidak valid — tanggal "dari" harus sebelum "sampai".</x-nq.status>
            @elseif ($bku === null)
                <x-nq.empty-state judul="Belum ada akun kas/bank">Tambahkan akun kas atau bank di Bagan Akun terlebih dahulu.</x-nq.empty-state>
            @else
                <p class="nq-lap-judul">{{ $bku['akun'] }}</p>
                <div class="nq-pb-tabel-wadah">
                    <table class="nq-pb-tabel">
                        <thead><tr><th>Tanggal</th><th>Nomor</th><th>Uraian</th><th class="nq-pb-num">Debit</th><th class="nq-pb-num">Kredit</th><th class="nq-pb-num">Saldo</th></tr></thead>
                        <tbody>
                            <tr><td colspan="5"><strong>Saldo awal</strong></td><td class="nq-pb-num nq-angka"><strong>{{ $rp($bku['saldo_awal']) }}</strong></td></tr>
                            @forelse ($bku['baris'] as $b)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::parse($b['tanggal'])->format('d/m/Y') }}</td>
                                    <td class="nq-kode">{{ $b['nomor'] }}</td>
                                    <td>{{ $b['uraian'] }}</td>
                                    <td class="nq-pb-num nq-angka">{{ $b['debit'] ? $rp($b['debit']) : '' }}</td>
                                    <td class="nq-pb-num nq-angka">{{ $b['kredit'] ? $rp($b['kredit']) : '' }}</td>
                                    <td @class(['nq-pb-num', 'nq-angka', 'nq-ku-negatif' => $b['saldo'] < 0])>{{ $rp($b['saldo']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="nq-pb-sub">Tidak ada mutasi pada rentang ini.</td></tr>
                            @endforelse
                            <tr><td colspan="5"><strong>Saldo akhir</strong></td><td class="nq-pb-num nq-angka"><strong>{{ $rp($bku['saldo_akhir']) }}</strong></td></tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
