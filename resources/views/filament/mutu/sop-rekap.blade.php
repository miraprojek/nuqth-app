{{-- Rekap konfirmasi versi SOP yang berlaku; yang belum mengonfirmasi tampil lebih dulu. --}}
@php $sudah = $rekap->whereNotNull('dikonfirmasi')->count(); $semua = $rekap->count(); @endphp
<div class="nq-ku">
    @if ($semua === 0)
        <x-nq.empty-state judul="Belum ada pegawai sasaran">Divisi atau jabatan sasaran belum punya pengurus aktif.</x-nq.empty-state>
    @else
        <x-nq.ringkas-angka label="Sudah membaca dan memahami" :nilai="$sudah.'/'.$semua">
            <x-nq.progres :nilai="$sudah / $semua * 100" :jenis="$sudah === $semua ? 'ok' : 'warn'" label="Pegawai yang sudah mengonfirmasi" />
        </x-nq.ringkas-angka>
        <table class="nq-lap-tabel">
            <thead><tr><th>Pegawai</th><th>Status</th></tr></thead>
            <tbody>
                @foreach ($rekap as $r)
                    <tr>
                        <td>{{ $r['nama'] }}</td>
                        <td>
                            @if ($r['dikonfirmasi'])
                                <x-nq.status jenis="ok">{{ $r['dikonfirmasi'] }}</x-nq.status>
                            @else
                                <x-nq.status jenis="warn">Belum</x-nq.status>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
