{{-- Hasil e-voting (setelah ditutup). Hanya agregat per kandidat — tidak ada data per pemilih. --}}
@php($h = (array) $e->hasil)
@php($total = max(1, (int) ($h['total_suara'] ?? 0)))
<div class="space-y-3 text-sm">
    <p>
        <span class="nq-angka">{{ $h['total_suara'] ?? 0 }}</span> suara dari <span class="nq-angka">{{ $h['total_pemilih'] ?? 0 }}</span> pemilih
        (partisipasi <span class="nq-angka">{{ ($h['total_pemilih'] ?? 0) > 0 ? number_format(($h['total_suara'] ?? 0) / $h['total_pemilih'] * 100, 1, ',', '.') : '0' }}%</span>)
        · dihitung {{ $e->dihitung_pada?->translatedFormat('j F Y H:i') }}
    </p>
    <ol class="space-y-2">
        @foreach (collect($h['kandidat'] ?? [])->sortByDesc('suara') as $k)
            <li class="rounded-xl border border-gray-200 p-3">
                <div class="flex items-center justify-between gap-3">
                    <span class="font-semibold">{{ $k['nomor_urut'] }}. {{ $k['nama'] }} @if ($loop->first && $k['suara'] > 0)<span class="ml-1 text-xs" style="color: var(--nuqth-primary)">✓ suara terbanyak</span>@endif</span>
                    <span class="nq-angka font-semibold">{{ $k['suara'] }} ({{ number_format($k['suara'] / $total * 100, 1, ',', '.') }}%)</span>
                </div>
                <div class="mt-2 h-2 rounded bg-gray-100"><div class="h-2 rounded" style="background: var(--nuqth-primary); width: {{ round($k['suara'] / $total * 100) }}%"></div></div>
            </li>
        @endforeach
    </ol>
</div>
