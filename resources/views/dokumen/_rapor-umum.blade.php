{{-- Mapel umum di rapor pondok (D-139): baca-saja dari rombel formal santri, dengan rata-rata sendiri. --}}
@if (! empty($d['umum']))
    <h2>Mata Pelajaran Umum (rombel formal {{ collect($d['umum'])->pluck('rombel')->unique()->implode(', ') }})</h2>
    <table class="grid">
        <thead><tr><th style="width:7mm">No</th><th>Mata Pelajaran</th><th style="width:12mm">KKM</th><th style="width:15mm">Nilai</th><th style="width:13mm">Predikat</th><th style="width:26mm">Keterangan</th></tr></thead>
        <tbody>
        @foreach ($d['umum'] as $i => $u)
            <tr>
                <td class="tengah">{{ $i + 1 }}</td>
                <td style="text-align:left">{{ $u['nama'] }}</td>
                <td class="angka">{{ $u['kkm'] }}</td>
                <td class="angka"><strong>{{ $u['nilai'] === null ? '—' : number_format((float) $u['nilai'], 0) }}</strong></td>
                <td class="tengah">{{ $u['predikat'] ?? '—' }}</td>
                <td class="tengah">@if (! $u['final'])Belum final @elseif ($u['tuntas'])<span class="tuntas">✓ Tuntas</span>@else<span class="belum">✗ Belum</span>@endif</td>
            </tr>
        @endforeach
        <tr><td colspan="3" class="kanan"><strong>Rata-rata mapel umum</strong></td><td class="angka"><strong>{{ $d['rata_umum'] === null ? '—' : number_format((float) $d['rata_umum'], 2, ',', '.') }}</strong></td><td colspan="2"></td></tr>
        </tbody>
    </table>
@endif
