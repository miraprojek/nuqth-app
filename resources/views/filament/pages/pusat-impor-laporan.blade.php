@php
    $warna = ['valid' => '#047857', 'dilewati' => '#b45309', 'galat' => '#b91c1c'];
    $label = ['valid' => 'Valid', 'dilewati' => 'Dilewati', 'galat' => 'Galat'];
@endphp

<div style="display:flex; flex-direction:column; gap:1.5rem">
    @if ($laporan)
        <x-filament::section>
            <x-slot name="heading">
                {{ $laporan['dry_run'] ? 'Hasil pemeriksaan (belum disimpan)' : 'Hasil impor' }}
            </x-slot>

            <div style="display:flex; gap:1.5rem; flex-wrap:wrap; margin-bottom:1rem">
                <div><div style="font-size:.75rem; color:#64748b">Total baris</div><div style="font-size:1.5rem; font-weight:700">{{ $laporan['ringkasan']['total'] }}</div></div>
                @foreach (['valid', 'dilewati', 'galat'] as $s)
                    <div><div style="font-size:.75rem; color:#64748b">{{ $label[$s] }}</div><div style="font-size:1.5rem; font-weight:700; color:{{ $warna[$s] }}">{{ $laporan['ringkasan'][$s] }}</div></div>
                @endforeach
                @unless ($laporan['dry_run'])
                    <div><div style="font-size:.75rem; color:#64748b">Disimpan</div><div style="font-size:1.5rem; font-weight:700">{{ $laporan['disimpan'] }}</div></div>
                @endunless
            </div>

            @foreach ($laporan['peringatan'] ?? [] as $p)
                <p style="color:#b91c1c; margin-bottom:.75rem">{{ $p }}</p>
            @endforeach

            <div style="max-height:28rem; overflow:auto">
                <table style="width:100%; border-collapse:collapse; font-size:.85rem">
                    <thead style="position:sticky; top:0; background:#f8fafc">
                        <tr>
                            <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0; width:4rem">Baris</th>
                            <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0; width:6rem">Status</th>
                            <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0">Data</th>
                            <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (collect($laporan['laporan'])->sortBy(fn ($l) => [$l['status'] === 'valid' ? 1 : 0, $l['baris']]) as $l)
                            <tr>
                                <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $l['baris'] }}</td>
                                <td style="padding:.4rem; border-bottom:1px solid #f1f5f9; color:{{ $warna[$l['status']] }}; font-weight:600">{{ $label[$l['status']] }}</td>
                                <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $l['label'] }}</td>
                                <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ implode(' ', $l['pesan']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Riwayat impor</x-slot>

        @if ($riwayat->isEmpty())
            <p style="color:#64748b">Belum ada impor.</p>
        @else
            <table style="width:100%; border-collapse:collapse; font-size:.85rem">
                <thead>
                    <tr>
                        @foreach (['Waktu', 'Jenis', 'Unit', 'Berkas', 'Baris', 'Berhasil', 'Dilewati', 'Galat', 'Oleh'] as $h)
                            <th style="text-align:left; padding:.4rem; border-bottom:1px solid #e2e8f0">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($riwayat as $b)
                        <tr>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9; white-space:nowrap">{{ $b->created_at?->translatedFormat('d M Y H.i') }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->jenis->getLabel() }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->unit?->nama ?? '—' }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->nama_berkas }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->jumlah_baris }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->jumlah_berhasil }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->jumlah_dilewati }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->jumlah_galat }}</td>
                            <td style="padding:.4rem; border-bottom:1px solid #f1f5f9">{{ $b->pembuat?->name ?? 'Sistem' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</div>
