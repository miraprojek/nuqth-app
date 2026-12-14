<x-filament-panels::page>
    @include('filament.pages.kehadiran._gaya')

    <div class="nq">
        <div class="nq-alat" style="align-items:flex-end">
            <div>
                <label class="nq-label">Kelas</label>
                <x-filament::input.wrapper style="min-width:14rem">
                    <x-filament::input.select wire:model.live="kelas">
                        <option value="">Semua kelas (ringkasan)</option>
                        @foreach ($pilihanKelas as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div><label class="nq-label">Dari</label><input type="date" class="nq-input" style="width:auto" wire:model.live="dari"></div>
            <div><label class="nq-label">Sampai</label><input type="date" class="nq-input" style="width:auto" wire:model.live="sampai" max="{{ now()->toDateString() }}"></div>
        </div>

        @if ($galat)
            <div class="nq-kosong">{{ $galat }}</div>
        @else
            <div class="nq-redup" style="margin-bottom:.5rem">{{ $data['judul'] }} · {{ $data['periode'] }}. Hari tanpa catatan dihitung “belum tercatat”, bukan alpa.</div>
            <div style="overflow-x:auto; border:1px solid var(--nq-garis); border-radius:.75rem">
                <table style="width:100%; border-collapse:collapse; font-size:.875rem; font-variant-numeric:tabular-nums">
                    <thead>
                        <tr style="text-align:left; border-bottom:1px solid var(--nq-garis)">
                            @foreach ($kolom as [$kunci, $judul])
                                <th style="padding:.55rem .7rem; white-space:nowrap; {{ in_array($kunci, ['nis', 'nama', 'unit', 'kelas'], true) ? '' : 'text-align:right' }}">{{ $judul }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['baris'] as $b)
                            <tr style="border-bottom:1px solid var(--nq-garis)">
                                @foreach ($kolom as [$kunci, $judul])
                                    @if ($kunci === 'persen')
                                        <td style="padding:.5rem .7rem; text-align:right; font-weight:600; color:{{ $b['persen'] !== null && $b['persen'] < 85 ? 'var(--nq-alpa)' : 'inherit' }}">{{ $b['persen'] === null ? '—' : number_format($b['persen'], 1, ',', '.').'%' }}</td>
                                    @elseif ($kunci === 'kelas' && isset($b['kelas_id']))
                                        <td style="padding:.5rem .7rem"><a href="{{ request()->url() }}?kelas={{ $b['kelas_id'] }}&dari={{ $this->dari }}&sampai={{ $this->sampai }}" style="text-decoration:underline">{{ $b['kelas'] }}</a></td>
                                    @else
                                        <td style="padding:.5rem .7rem; {{ in_array($kunci, ['nis', 'nama', 'unit', 'kelas'], true) ? '' : 'text-align:right' }}; {{ $kunci === 'alpa' && ($b['alpa'] ?? 0) > 0 ? 'color:var(--nq-alpa); font-weight:600' : '' }}">{{ $b[$kunci] ?? '' }}</td>
                                    @endif
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($kolom) }}" style="padding:1rem; text-align:center" class="nq-redup">Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
