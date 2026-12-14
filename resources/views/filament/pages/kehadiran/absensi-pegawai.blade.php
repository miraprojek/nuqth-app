<x-filament-panels::page>
    @include('filament.pages.kehadiran._gaya')

    <div class="nq">
        <div class="nq-alat" style="align-items:center">
            <input type="date" class="nq-input" style="width:auto" wire:model.live="tanggal" max="{{ now()->toDateString() }}" aria-label="Tanggal">
            <x-filament::input.wrapper style="min-width:12rem">
                <x-filament::input.select wire:model.live="unit" aria-label="Unit">
                    <option value="">Semua unit</option>
                    @foreach ($pilihanUnit as $id => $nama)
                        <option value="{{ $id }}">{{ $nama }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            @if ($bolehCatat)
                <button type="button" class="nq-tombol" wire:click="semuaHadir">Semua hadir</button>
            @endif
        </div>

        <div style="overflow-x:auto; border:1px solid var(--nq-garis); border-radius:.75rem">
            <table style="width:100%; border-collapse:collapse; font-size:.875rem">
                <thead>
                    <tr style="text-align:left; border-bottom:1px solid var(--nq-garis)">
                        <th style="padding:.55rem .7rem">Pegawai</th>
                        <th style="padding:.55rem .7rem">Status</th>
                        <th style="padding:.55rem .7rem">Masuk</th>
                        <th style="padding:.55rem .7rem">Pulang</th>
                        <th style="padding:.55rem .7rem">Keterangan</th>
                        <th style="padding:.55rem .7rem; white-space:nowrap">{{ $bulan }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pegawai as $p)
                        @php $r = $rekap[$p->id] ?? null; @endphp
                        <tr style="border-bottom:1px solid var(--nq-garis)" wire:key="p-{{ $p->id }}">
                            <td style="padding:.45rem .7rem">
                                <div class="nq-nama">{{ $p->nama() }}</div>
                                <div class="nq-redup" style="font-size:.75rem">{{ $p->jenis->getLabel() }} · {{ $p->unit?->kode ?? 'Lintas unit' }}</div>
                            </td>
                            <td style="padding:.45rem .7rem; min-width:9rem">
                                <select class="nq-input" wire:model="baris.{{ $p->id }}.status" @disabled(! $bolehCatat) aria-label="Status {{ $p->nama() }}">
                                    <option value="">—</option>
                                    @foreach ($pilihanStatus as $s)
                                        <option value="{{ $s->value }}">{{ $s->getLabel() }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td style="padding:.45rem .7rem"><input type="time" class="nq-input" style="min-width:7rem" wire:model="baris.{{ $p->id }}.jam_masuk" @disabled(! $bolehCatat)></td>
                            <td style="padding:.45rem .7rem"><input type="time" class="nq-input" style="min-width:7rem" wire:model="baris.{{ $p->id }}.jam_pulang" @disabled(! $bolehCatat)></td>
                            <td style="padding:.45rem .7rem"><input type="text" class="nq-input" style="min-width:10rem" maxlength="255" wire:model="baris.{{ $p->id }}.keterangan" @disabled(! $bolehCatat)></td>
                            <td style="padding:.45rem .7rem; white-space:nowrap; font-variant-numeric:tabular-nums" class="nq-redup">
                                @if ($r)
                                    H {{ $r['hadir'] + $r['dinas_luar'] }} · S {{ $r['sakit'] }} · I {{ $r['izin'] + $r['cuti'] }} · A {{ $r['alpa'] }}<br>Jurnal {{ $r['jurnal'] }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="padding:1rem; text-align:center" class="nq-redup">Tidak ada pegawai aktif.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($bolehCatat && $pegawai->isNotEmpty())
            <div class="nq-bawah">
                <div class="nq-bawah-isi" style="justify-content:flex-end">
                    <button type="button" class="nq-tombol nq-tombol-utama nq-simpan" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan">Simpan absensi</button>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
