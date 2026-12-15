<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex; gap:1rem; align-items:center; flex-wrap:wrap">
            <label for="pilih-kelas" style="font-weight:600">Kelas</label>
            <div style="min-width:18rem">
                <x-filament::input.wrapper>
                    <x-filament::input.select id="pilih-kelas" wire:model.live="kelas">
                        @foreach ($pilihan as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            @if ($kelasTerpilih)
                <span style="color:#64748b; font-size:.875rem">
                    Wali kelas: {{ $kelasTerpilih->waliKelas?->nama() ?? '—' }} ·
                    Ruang: {{ $kelasTerpilih->ruang?->kode ?? '—' }} ·
                    Profil jam: {{ $kelasTerpilih->profil_jam->getLabel() }}
                </span>
            @endif
        </div>
    </x-filament::section>

    @if (! $kelasTerpilih)
        <x-filament::section>Belum ada kelas di tahun ajaran aktif.</x-filament::section>
    @elseif ($jam->isEmpty())
        <x-filament::section>Jam pelajaran untuk unit & profil ini belum diatur.</x-filament::section>
    @else
        <div style="overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; font-size:.85rem; background:white" class="dark:bg-gray-900">
                <thead>
                    <tr>
                        <th style="border:1px solid #e2e8f0; padding:.5rem; text-align:left; width:9rem">Jam</th>
                        @foreach ($hari as $h)
                            <th style="border:1px solid #e2e8f0; padding:.5rem; text-align:left">{{ $h->getLabel() }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jam as $j)
                        <tr @if ($j->is_istirahat) style="background:#f1f5f9" @endif>
                            <td style="border:1px solid #e2e8f0; padding:.5rem; white-space:nowrap">{{ $j->label() }}</td>
                            @if ($j->is_istirahat)
                                <td colspan="{{ count($hari) }}" style="border:1px solid #e2e8f0; padding:.5rem; text-align:center; color:#64748b">Istirahat</td>
                            @else
                                @foreach ($hari as $h)
                                    @php($slot = $isi[$h->value][$j->id] ?? null)
                                    <td style="border:1px solid #e2e8f0; padding:.5rem; vertical-align:top">
                                        @if ($slot)
                                            @if ($bolehUbah)
                                                <a href="{{ \App\Filament\Resources\Jadwal\JadwalResource::getUrl('edit', ['record' => $slot]) }}" style="font-weight:600; color:#047857">{{ $slot->mapelKelas->mapel->nama }}</a>
                                            @else
                                                <span style="font-weight:600">{{ $slot->mapelKelas->mapel->nama }}</span>
                                            @endif
                                            <div style="color:#475569">{{ $slot->mapelKelas->pengampu?->nama() ?? '—' }}</div>
                                            @if ($slot->ruang)
                                                <div style="color:#94a3b8; font-size:.75rem">{{ $slot->ruang->kode }}</div>
                                            @endif
                                        @else
                                            <span style="color:#cbd5e1">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
