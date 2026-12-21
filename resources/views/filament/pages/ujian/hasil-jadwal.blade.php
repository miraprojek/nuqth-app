<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <div class="nq-uj-bento">
            <x-nq.ringkas-angka label="Rata-rata nilai" :nilai="$tampil($ringkas['rata'])" :ket="$ringkas['dinilai'].' dari '.$ringkas['total'].' peserta sudah bernilai · KKM '.$ujian->mapel->kkm">
                <div class="nq-uj-lencana"><x-nq.status :jenis="$ujian->tampilkan_nilai ? 'ok' : 'netral'">{{ $ujian->tampilkan_nilai ? 'Nilai terlihat peserta' : 'Nilai belum dipublikasikan' }}</x-nq.status></div>
            </x-nq.ringkas-angka>
            <x-nq.ringkas-angka label="Selesai mengerjakan" :nilai="$ringkas['selesai'].'/'.$ringkas['total']" :ket="$ringkas['tuntas'].' tuntas KKM'">
                <x-nq.progres :nilai="$ringkas['total'] > 0 ? $ringkas['selesai'] / $ringkas['total'] * 100 : 0" label="Peserta selesai" />
            </x-nq.ringkas-angka>
            <x-nq.ringkas-angka label="Menunggu koreksi" :nilai="$ringkas['tunggu']" ket="Peserta dengan uraian yang belum dinilai">
                @if ($ringkas['terkirim'] > 0)<div class="nq-uj-lencana"><x-nq.status jenis="info">Sudah dikirim ke lembar nilai</x-nq.status></div>@endif
            </x-nq.ringkas-angka>
        </div>

        <x-filament::tabs label="Bagian hasil">
            <x-filament::tabs.item :active="! in_array($tab, ['koreksi', 'analisis'], true)" wire:click="pilihTab('nilai')" icon="heroicon-o-table-cells">Nilai</x-filament::tabs.item>
            <x-filament::tabs.item :active="$tab === 'koreksi'" wire:click="pilihTab('koreksi')" icon="heroicon-o-pencil-square" :badge="$ringkas['tunggu'] ?: null">Koreksi uraian</x-filament::tabs.item>
            <x-filament::tabs.item :active="$tab === 'analisis'" wire:click="pilihTab('analisis')" icon="heroicon-o-chart-bar">Analisis butir</x-filament::tabs.item>
        </x-filament::tabs>

        @if ($tab === 'koreksi')
            @include('filament.pages.ujian.hasil-koreksi')
        @elseif ($tab === 'analisis')
            @include('filament.pages.ujian.hasil-analisis')
        @else
            @forelse ($rekap['rombel'] as $r)
                <section class="nq-akd-lembar" aria-label="Nilai {{ $r['kelas'] }}" wire:key="rombel-{{ $r['kelas_id'] }}">
                    <div class="nq-akd-bilah">
                        <strong>{{ $r['kelas'] }}</strong>
                        <div class="nq-akd-info nq-angka"><span>Rata-rata {{ $tampil($r['rata']) }}</span><span>Tertinggi {{ $tampil($r['tertinggi']) }}</span><span>Terendah {{ $tampil($r['terendah']) }}</span><span>Tuntas {{ $r['tuntas'] }}/{{ $r['dinilai'] }}</span></div>
                    </div>
                    <div class="nq-akd-gulir" tabindex="0" role="region" aria-label="Tabel nilai {{ $r['kelas'] }}">
                        <table class="nq-tabel">
                            <thead><tr><th>{{ istilah('santri') }}</th><th class="nq-kanan">Terjawab</th><th class="nq-kanan">Objektif</th><th class="nq-kanan">Uraian</th><th class="nq-kanan">Nilai</th><th>Keterangan</th></tr></thead>
                            <tbody>
                                @foreach ($r['baris'] as $b)
                                    <tr>
                                        <td><strong>{{ $b['nama'] }}</strong><br><small class="nq-kode">{{ $b['nomor'] ?: $b['nis'] }}</small></td>
                                        <td class="nq-kanan">{{ $b['soal'] > 0 ? $b['terjawab'].'/'.$b['soal'] : '—' }}</td>
                                        <td class="nq-kanan">{{ $tampil($b['objektif']) }}</td>
                                        <td class="nq-kanan">{{ $tampil($b['esai']) }}</td>
                                        <td class="nq-kanan"><strong>{{ $tampil($b['nilai']) }}</strong></td>
                                        <td>
                                            @if ($b['menunggu'])<x-nq.status jenis="warn">Menunggu koreksi</x-nq.status>
                                            @elseif ($b['nilai'] === null)<x-nq.status jenis="netral">{{ $b['status'] }}</x-nq.status>
                                            @elseif ($b['nilai'] >= $rekap['kkm'])<x-nq.status jenis="ok">Tuntas</x-nq.status>
                                            @else<x-nq.status jenis="danger">Belum tuntas</x-nq.status>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <x-nq.empty-state ikon="heroicon-o-table-cells" judul="Belum ada peserta">Aktifkan jadwal dulu agar peserta tersusun dari rombel.</x-nq.empty-state>
            @endforelse
        @endif
    </div>
</x-filament-panels::page>
