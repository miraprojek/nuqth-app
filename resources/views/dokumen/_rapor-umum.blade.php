{{-- Mapel umum di rapor pondok (D-139): baca-saja dari rombel formal santri, dengan rata-rata sendiri. --}}
@if (! empty($d['umum']))
    @php($nilaiId = fn (mixed $n, int $desimal): string => \App\Support\Format\AngkaId::nilai($n === null ? null : (float) $n, $desimal))
    <div class="bar">Mata Pelajaran Umum (rombel formal {{ collect($d['umum'])->pluck('rombel')->unique()->implode(', ') }})</div>
    <table class="nilai">
        <thead><tr><th style="width: 8mm">No</th><th>Mata Pelajaran</th><th style="width: 14mm">KKM</th><th style="width: 16mm">Nilai</th><th style="width: 18mm">Predikat</th><th style="width: 26mm">Keterangan</th></tr></thead>
        <tbody>
        @foreach ($d['umum'] as $i => $u)
            <tr class="{{ $i % 2 ? 'zebra' : '' }}">
                <td class="n">{{ $i + 1 }}</td>
                <td>{{ $u['nama'] }}</td>
                <td class="n">{{ $u['kkm'] }}</td>
                <td class="n"><strong>{{ $nilaiId($u['nilai'], 0) }}</strong></td>
                <td class="n">{{ $u['predikat'] ?? '–' }}</td>
                <td class="n">@if (! $u['final'])Belum final @elseif ($u['tuntas'])<span class="tuntas">✓ Tuntas</span>@else<span class="merah">✗ Belum</span>@endif</td>
            </tr>
        @endforeach
        <tr class="rekap"><td colspan="3" class="u">Rata-rata mapel umum</td><td class="n">{{ $nilaiId($d['rata_umum'], 2) }}</td><td colspan="2"></td></tr>
        </tbody>
    </table>
@endif
