{{-- Laporan & riwayat Pusat Impor — UI v2 Sesi B (§15A.5): ringkasan <x-nq.ringkas-angka> + progres tumpuk berlegenda,
     status baris lencana (ikon + teks), tabel bento dengan angka tabular rata kanan. Tanpa HEX: warna dari token. --}}
@php
    $jenis = ['valid' => 'ok', 'dilewati' => 'warn', 'galat' => 'danger'];
    $label = ['valid' => 'Valid', 'dilewati' => 'Dilewati', 'galat' => 'Galat'];
    $kelasProgres = ['valid' => 'nq-progres-ok', 'dilewati' => 'nq-progres-warn', 'galat' => 'nq-progres-danger'];
@endphp

<div class="nq-op">
    @if ($laporan)
        @php $r = $laporan['ringkasan']; $total = max(1, (int) $r['total']); @endphp
        <x-nq.ringkas-angka
            :label="$laporan['dry_run'] ? 'Hasil pemeriksaan (belum disimpan)' : 'Hasil impor'"
            :nilai="number_format((int) $r['total'], 0, ',', '.')"
            :ket="$laporan['dry_run'] ? 'Total baris diperiksa — belum ada data yang disimpan.' : 'Total baris · '.number_format((int) $laporan['disimpan'], 0, ',', '.').' disimpan'">
            <div class="nq-progres-tumpuk" role="img" aria-label="Valid {{ $r['valid'] }}, dilewati {{ $r['dilewati'] }}, galat {{ $r['galat'] }}">
                @foreach (['valid', 'dilewati', 'galat'] as $s)
                    <span class="{{ $kelasProgres[$s] }}" style="width: {{ round(((int) $r[$s]) / $total * 100, 1) }}%"></span>
                @endforeach
            </div>
            <div class="nq-op-legenda">
                @foreach (['valid', 'dilewati', 'galat'] as $s)
                    <x-nq.status :jenis="$jenis[$s]">{{ $label[$s] }} <span class="nq-angka">{{ number_format((int) $r[$s], 0, ',', '.') }}</span></x-nq.status>
                @endforeach
                @unless ($laporan['dry_run'])
                    <x-nq.status jenis="zamrud">Disimpan <span class="nq-angka">{{ number_format((int) $laporan['disimpan'], 0, ',', '.') }}</span></x-nq.status>
                @endunless
            </div>
            @if (($laporan['peringatan'] ?? []) !== [])
                <ul class="nq-op-daftar-galat">
                    @foreach ($laporan['peringatan'] as $p)
                        <li><x-nq.status jenis="danger" class="nq-l-lebar">{{ $p }}</x-nq.status></li>
                    @endforeach
                </ul>
            @endif
        </x-nq.ringkas-angka>

        <section class="nq-op-kartu nq-op-kartu-flush" aria-labelledby="judul-baris-impor">
            <header class="nq-op-kartu-kepala">
                <h2 id="judul-baris-impor">Rincian per baris</h2>
                <span class="nq-op-redup">Galat & dilewati ditampilkan lebih dulu</span>
            </header>
            <div class="nq-op-gulir-tinggi">
                <table class="nq-op-tabel">
                    <thead>
                        <tr>
                            <th scope="col" class="nq-op-num nq-op-kecil">Baris</th>
                            <th scope="col" class="nq-op-kecil">Status</th>
                            <th scope="col">Data</th>
                            <th scope="col">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (collect($laporan['laporan'])->sortBy(fn ($l) => [$l['status'] === 'valid' ? 1 : 0, $l['baris']]) as $l)
                            <tr>
                                <td class="nq-op-num nq-angka">{{ $l['baris'] }}</td>
                                <td><x-nq.status :jenis="$jenis[$l['status']] ?? 'netral'">{{ $label[$l['status']] ?? $l['status'] }}</x-nq.status></td>
                                <td>{{ $l['label'] }}</td>
                                <td class="nq-op-pesan-sel">{{ implode(' ', $l['pesan']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <section class="nq-op-kartu nq-op-kartu-flush" aria-labelledby="judul-riwayat-impor">
        <header class="nq-op-kartu-kepala">
            <h2 id="judul-riwayat-impor">Riwayat impor</h2>
            <span class="nq-op-redup">10 terakhir</span>
        </header>

        @if ($riwayat->isEmpty())
            <x-nq.empty-state ikon="kosong">Belum ada impor.</x-nq.empty-state>
        @else
            <div class="nq-op-gulir">
                <table class="nq-op-tabel">
                    <thead>
                        <tr>
                            <th scope="col">Waktu</th>
                            <th scope="col">Jenis</th>
                            <th scope="col">Unit</th>
                            <th scope="col">Berkas</th>
                            <th scope="col" class="nq-op-num">Baris</th>
                            <th scope="col" class="nq-op-num">Berhasil</th>
                            <th scope="col" class="nq-op-num">Dilewati</th>
                            <th scope="col" class="nq-op-num">Galat</th>
                            <th scope="col">Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($riwayat as $b)
                            <tr>
                                <td class="nq-angka" style="white-space: nowrap">{{ $b->created_at?->translatedFormat('d M Y H.i') }}</td>
                                <td>{{ $b->jenis->getLabel() }}</td>
                                <td>{{ $b->unit?->nama ?? '—' }}</td>
                                <td class="nq-op-pesan-sel">{{ $b->nama_berkas }}</td>
                                <td class="nq-op-num">{{ number_format($b->jumlah_baris, 0, ',', '.') }}</td>
                                <td class="nq-op-num">{{ number_format($b->jumlah_berhasil, 0, ',', '.') }}</td>
                                <td class="nq-op-num">{{ number_format($b->jumlah_dilewati, 0, ',', '.') }}</td>
                                <td class="nq-op-num">{{ number_format($b->jumlah_galat, 0, ',', '.') }}</td>
                                <td>{{ $b->pembuat?->name ?? 'Sistem' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
