<x-filament-panels::page>
    <div class="nq nq-dasbor">
        @if ($baris === [])
            <x-nq.empty-state judul="Belum ada data kinerja" ikon="orang">Rapor kinerja tampil untuk {{ mb_strtolower(istilah('ustadz')) }} aktif yang terhubung dengan akun.</x-nq.empty-state>
        @else
            <div class="nq-tabel-ctn">
                <table class="nq-tabel" data-testid="rapor-kinerja">
                    <thead>
                        <tr>
                            <th>{{ istilah('ustadz') }}</th>
                            @foreach ($label as $l)<th class="text-end">{{ $l }}</th>@endforeach
                            <th class="text-end">Administrasi</th>
                            <th class="text-end">Skor</th>
                            <th>Kategori</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($baris as $b)
                            @php $k = $b['kategori'] ? \App\Enums\KategoriMutu::from($b['kategori']) : null; @endphp
                            <tr wire:key="kinerja-{{ $b['pegawai_id'] }}">
                                <td><strong>{{ $b['nama'] }}</strong>@if ($semua && $b['unit'])<br><small class="nq-bidang-ket">{{ $b['unit'] }}</small>@endif</td>
                                @foreach (array_keys($label) as $kunci)
                                    <td class="nq-angka text-end">{{ $b['komponen'][$kunci] === null ? '—' : number_format($b['komponen'][$kunci], 1, ',', '.') }}</td>
                                @endforeach
                                <td class="nq-angka text-end">{{ $b['administrasi'] }}/{{ $b['administrasi_total'] }}</td>
                                <td class="nq-angka text-end"><strong>{{ $b['skor'] ?? '—' }}</strong></td>
                                <td>
                                    @if ($k)
                                        <x-nq.status :jenis="$k->jenis()">{{ $k->getLabel() }}</x-nq.status>
                                    @else
                                        <x-nq.status jenis="netral">Data belum cukup</x-nq.status>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="nq-bidang-ket">Kehadiran & jurnal: 30 hari terakhir. Ketepatan nilai dihitung setelah tenggat input nilai lewat. Supervisi: nilai terakhir dalam 12 bulan. Administrasi: butir checklist terverifikasi semester ini.</p>
        @endif
    </div>
</x-filament-panels::page>
