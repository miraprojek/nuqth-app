<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex; gap:1.5rem; align-items:end; flex-wrap:wrap">
            <div style="min-width:18rem">
                <label for="kelas-asal" style="display:block; font-weight:600; margin-bottom:.25rem">Kelas asal</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="kelas-asal" wire:model.live="kelasAsal">
                        <option value="">— pilih kelas —</option>
                        @foreach ($pilihanAsal as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div>
                <label for="tanggal" style="display:block; font-weight:600; margin-bottom:.25rem">Tanggal efektif</label>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" id="tanggal" wire:model.live="tanggal" />
                </x-filament::input.wrapper>
            </div>
        </div>
        @if ($asalTerpilih && $tujuan === [])
            <p style="color:#b45309; margin-top:1rem">
                Belum ada kelas di tahun ajaran berikutnya untuk unit ini. Buat tahun ajaran & kelas tujuan terlebih dahulu (kecuali semua {{ mb_strtolower(istilah('santri')) }} lulus).
            </p>
        @endif
    </x-filament::section>

    @if ($galat !== [])
        <x-filament::section>
            <x-slot name="heading"><span style="color:#b91c1c">Belum dapat diproses</span></x-slot>
            <ul style="list-style:disc; padding-left:1.25rem; color:#b91c1c">
                @foreach ($galat as $g)
                    <li>{{ $g }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    @if ($pratinjau)
        <x-filament::section>
            <x-slot name="heading">{{ $pratinjau['dry_run'] ? 'Pratinjau (belum disimpan)' : 'Selesai diproses' }}</x-slot>
            <p>
                Naik: <strong>{{ $pratinjau['ringkasan']['naik'] }}</strong> ·
                Tinggal: <strong>{{ $pratinjau['ringkasan']['tinggal'] }}</strong> ·
                Lulus: <strong>{{ $pratinjau['ringkasan']['lulus'] }}</strong>
            </p>
            @if ($pratinjau['per_tujuan'] !== [])
                <p style="color:#475569; margin-top:.5rem">
                    Kelas tujuan:
                    @foreach ($pratinjau['per_tujuan'] as $nama => $jumlah)
                        {{ $nama }} ({{ $jumlah }})@if (! $loop->last), @endif
                    @endforeach
                </p>
            @endif
        </x-filament::section>
    @endif

    @if ($santri->isNotEmpty())
        <x-filament::section>
            <x-slot name="heading">{{ istilah('santri') }} {{ $asalTerpilih?->nama }} ({{ $santri->count() }})</x-slot>
            <table style="width:100%; border-collapse:collapse; font-size:.875rem">
                <thead>
                    <tr>
                        <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0">NIS</th>
                        <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0">Nama</th>
                        <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0; width:10rem">Aksi</th>
                        <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0; width:16rem">Kelas tujuan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($santri as $s)
                        <tr wire:key="santri-{{ $s->id }}">
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $s->nis }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $s->nama }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:model.live="items.{{ $s->id }}.aksi" aria-label="Aksi {{ $s->nama }}">
                                        <option value="naik">Naik</option>
                                        <option value="tinggal">Tinggal</option>
                                        <option value="lulus">Lulus</option>
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">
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
                                    <span style="color:#64748b">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @elseif ($asalTerpilih)
        <x-filament::section>Tidak ada {{ mb_strtolower(istilah('santri')) }} aktif di kelas ini.</x-filament::section>
    @endif
</x-filament-panels::page>
