@php($rp = fn (int $n): string => ($n < 0 ? '−' : '') . 'Rp' . number_format(abs($n), 0, ',', '.'))
<div class="nq-pb-tabel-wadah">
    <table class="nq-pb-tabel">
        <thead><tr><th>Uraian</th><th class="nq-pb-num">Anggaran</th><th class="nq-pb-num">Realisasi</th><th class="nq-pb-num">Sisa</th><th class="nq-pb-num">%</th></tr></thead>
        <tbody>
            @foreach ($baris as $b)
                <tr>
                    <td>{{ $b['uraian'] }}<span class="nq-pb-sub">{{ $b['akun'] }}</span></td>
                    <td class="nq-pb-num nq-angka">{{ $rp($b['anggaran']) }}</td>
                    <td class="nq-pb-num nq-angka">{{ $rp($b['realisasi']) }}</td>
                    <td @class(['nq-pb-num', 'nq-angka', 'nq-ku-negatif' => $b['sisa'] < 0])>{{ $rp($b['sisa']) }}</td>
                    <td class="nq-pb-num">
                        @if ($b['persen'] > 100)
                            <x-nq.status jenis="danger">✕ {{ $b['persen'] }}%</x-nq.status>
                        @elseif ($b['persen'] >= 90)
                            <x-nq.status jenis="warn">! {{ $b['persen'] }}%</x-nq.status>
                        @else
                            <span class="nq-angka">{{ $b['persen'] }}%</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
