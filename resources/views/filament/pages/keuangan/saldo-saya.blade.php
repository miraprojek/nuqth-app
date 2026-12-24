@php use App\Accounting\Rupiah; @endphp
<x-filament-panels::page>
    <div class="nq-ku nq-sub">
        <x-nq.ringkas-angka label="Saldo belanja" :nilai="Rupiah::format($saldo)" ket="Hanya untuk belanja di koperasi dan laundry, tidak bisa diuangkan.">
            @if ($pin === 'aktif')
                <x-nq.status jenis="ok">PIN belanja aktif</x-nq.status>
            @elseif ($pin === 'terkunci')
                <x-nq.status jenis="danger">PIN terkunci sementara. Tunggu 15 menit atau hubungi bendahara.</x-nq.status>
            @else
                <x-nq.status jenis="warn">Belum ada PIN. Pasang PIN dulu supaya saldo bisa dipakai.</x-nq.status>
            @endif
        </x-nq.ringkas-angka>

        <section class="nq-lap" aria-label="Riwayat saldo">
            <h2 class="nq-lap-judul">Riwayat saldo</h2>
            <p class="nq-lap-sub">50 catatan terakhir</p>
            @if ($riwayat === [])
                <x-nq.empty-state judul="Belum ada riwayat">Reward yang disetujui dan belanja Anda akan tampil di sini.</x-nq.empty-state>
            @else
                <table class="nq-lap-tabel">
                    <thead><tr><th>Uraian</th><th class="nq-lap-n">Jumlah</th><th class="nq-lap-n">Saldo</th></tr></thead>
                    <tbody>
                        @foreach ($riwayat as $r)
                            <tr>
                                <td><strong>{{ $r['judul'] }}</strong> · {{ $r['tanggal'] }}@if ($r['rinci'] !== '')<br><span class="nq-ku-dampak-catatan">{{ $r['rinci'] }}</span>@endif</td>
                                <td class="nq-lap-n">{{ $r['jumlah'] > 0 ? '+' : '' }}{{ Rupiah::format($r['jumlah']) }}</td>
                                <td class="nq-lap-n">{{ Rupiah::format($r['saldo']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-filament-panels::page>
