<x-filament-panels::page>
    <div class="nq nq-dasbor">
        @if ($a['total'] === 0)
            <x-nq.empty-state judul="Belum ada nilai semester ini" ikon="kosong">Analitik tampil setelah {{ mb_strtolower(istilah('ustadz')) }} menginput nilai di menu Input Nilai.</x-nq.empty-state>
        @else
            <section class="nq-kpi" data-testid="analitik-ringkas">
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Rata-rata nilai</span><strong class="nq-kpi-angka nq-angka">{{ number_format((float) $a['rata'], 1, ',', '.') }}</strong></div>
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Ketuntasan</span><strong class="nq-kpi-angka nq-angka">{{ number_format((float) $a['tuntas'], 1, ',', '.') }}%</strong></div>
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Entri nilai</span><strong class="nq-kpi-angka nq-angka">{{ number_format($a['total'], 0, ',', '.') }}</strong></div>
            </section>

            <x-filament::section heading="Sebaran nilai">
                @php $maks = max(1, max($a['sebaran'])); @endphp
                <ol class="nq-grafik" aria-label="Sebaran nilai">
                    @foreach ($a['sebaran'] as $rentang => $n)
                        <li class="nq-grafik-hari {{ $loop->first ? 'nq-grafik-merah' : 'nq-grafik-hijau' }}">
                            {{-- Rentang terendah ditandai ✕ (batang Obsidian), lainnya ✓ (zamrud cerah) — simbol, bukan warna saja (D-114). --}}
                            <span class="nq-grafik-nilai nq-angka">{{ $loop->first ? '✕' : '✓' }} {{ number_format($n, 0, ',', '.') }}</span>
                            <span class="nq-grafik-batang" style="height: {{ round($n / $maks * 8, 2) }}rem"></span>
                            <span class="nq-grafik-tanggal">{{ $rentang }}</span>
                        </li>
                    @endforeach
                </ol>
            </x-filament::section>

            <div class="nq-dasbor-dua">
                @foreach (['kelas' => 'Per kelas', 'mapel' => 'Per mapel'] as $kunci => $judul)
                    <x-filament::section :heading="$judul">
                        <div class="nq-tabel-ctn">
                            <table class="nq-tabel">
                                <thead><tr><th>{{ $kunci === 'kelas' ? 'Kelas' : 'Mapel' }}</th><th class="text-end">Rata-rata</th><th class="text-end">Tuntas</th><th>Status</th></tr></thead>
                                <tbody>
                                    @foreach ($a[$kunci] as $r)
                                        @php $k = \App\Enums\KategoriMutu::dariSkor($r['tuntas']); @endphp
                                        <tr>
                                            <td>{{ $r[$kunci] }}</td>
                                            <td class="nq-angka text-end">{{ number_format($r['rata'], 1, ',', '.') }}</td>
                                            <td class="nq-angka text-end">{{ number_format($r['tuntas'], 1, ',', '.') }}%</td>
                                            <td><x-nq.status :jenis="$k->jenis()">{{ $k->getLabel() }}</x-nq.status></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-filament::section>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
