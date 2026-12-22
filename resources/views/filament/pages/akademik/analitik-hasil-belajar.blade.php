@php
    use App\Support\Grafik\GrafikSvg as G;
    use App\Support\Format\AngkaId;
    $f = fn (?float $v): string => AngkaId::nilai($v);
    $kkm = fn (?float $v): string => AngkaId::nilai($v, $v !== null && floor($v) != $v ? 2 : 0);
    $st = ['merah' => ['danger', 'Merah'], 'kuning' => ['warn', 'Kuning'], 'hijau' => ['ok', 'Hijau']];
@endphp
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section>
            <div class="nq-akd-filter">
                <label class="nq-akd-label">
                    <span>Jalur</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="jalur" data-nq-tur="analitik-jalur">
                            <option value="pondok_tmi">Pondok TMI</option>
                            <option value="formal">Formal (SMP/SMA/SMK)</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-akd-label">
                    <span>Cakupan</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="kelasId">
                            @if ($bolehLembaga)<option value="">Seluruh rombel</option>@endif
                            @foreach ($pilihanKelas as $id => $nama)
                                <option value="{{ $id }}">{{ $nama }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-akd-label">
                    <span>Semester</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="semester">
                            <option value="1">Ganjil</option>
                            <option value="2">Genap</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                @if ($urlLaporan)
                    <div class="nq-an-aksi">
                        <x-filament::button tag="a" :href="$urlLaporan" icon="heroicon-o-printer" color="gray" data-nq-tur="analitik-cetak">Cetak laporan PDF</x-filament::button>
                    </div>
                @endif
            </div>
        </x-filament::section>

        @if ($laporan === null || $laporan['kpi']['santri'] === 0)
            <x-nq.empty-state ikon="kosong" judul="Belum ada data">{{ $pilihanKelas === [] ? 'Belum ada rombel jalur ini di tahun ajaran aktif yang bisa Anda lihat.' : 'Analitik tampil setelah nilai rombel terisi.' }}</x-nq.empty-state>
        @else
            @php $L = $laporan; $K = $L['kpi']; @endphp
            <p><span class="nq-an-lencana" data-final="{{ $L['sementara'] ? 0 : 1 }}">{{ $L['sementara'] ? '▲ Data sementara — masih ada nilai belum final' : '✓ Data final' }}</span></p>
            <section class="nq-kpi" data-testid="analitik-kpi">
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Santri dianalisis</span><strong class="nq-kpi-angka nq-angka">{{ $K['santri'] }}</strong>@if ($K['belum_bernilai'] > 0)<span class="nq-kpi-label">{{ $K['belum_bernilai'] }} santri belum punya nilai, tidak dihitung</span>@endif</div>
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Rata-rata nilai</span><strong class="nq-kpi-angka nq-angka">{{ $f($K['rata']) }}</strong></div>
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Ketuntasan</span><strong class="nq-kpi-angka nq-angka">{{ AngkaId::persen($K['tuntas_persen']) }}</strong><span class="nq-kpi-label">nilai mapel ≥ KKM</span></div>
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Peringatan dini</span><strong class="nq-kpi-angka nq-angka">{{ $K['ews']['merah'] + $K['ews']['kuning'] }}</strong>
                    <span class="nq-kpi-label">✕ {{ $K['ews']['merah'] }} merah · ▲ {{ $K['ews']['kuning'] }} kuning</span></div>
            </section>

            <div class="nq-an-grid">
                <x-filament::section heading="Tren rata-rata per semester"><div class="nq-an-grafik">{!! G::garis($L['tren']['label'], [['nama' => 'Rata-rata', 'nilai' => $L['tren']['nilai']]], $L['kkm']) !!}</div></x-filament::section>
                <x-filament::section heading="Sebaran rata-rata santri"><div class="nq-an-grafik">{!! G::distribusi($L['distribusi'], $L['kkm']) !!}</div></x-filament::section>
                <x-filament::section heading="Profil rumpun"><div class="nq-an-grafik nq-an-radar">{!! G::radar($L['rumpun']['sumbu'], [['nama' => 'Rata-rata', 'nilai' => $L['rumpun']['nilai']]]) !!}</div></x-filament::section>
                <x-filament::section heading="Rata-rata per mapel"><div class="nq-an-grafik">{!! G::batang(array_map(fn ($m) => ['label' => $m['nama'], 'nilai' => $m['rata'], 'kkm' => $m['kkm']], $L['mapel'])) !!}</div></x-filament::section>
            </div>

            <x-filament::section heading="Tabel per mata pelajaran">
                <div class="nq-tabel-ctn">
                    <table class="nq-tabel">
                        <thead><tr><th>Mapel</th><th class="text-end">KKM</th><th class="text-end">Rata-rata</th><th class="text-end">Min</th><th class="text-end">Maks</th><th class="text-end">Tuntas</th><th class="text-end">&lt; KKM</th></tr></thead>
                        <tbody>
                            @foreach ($L['mapel'] as $m)
                                <tr>
                                    <td>{{ $m['nama'] }}</td><td class="nq-angka text-end">{{ $kkm($m['kkm']) }}</td>
                                    <td class="nq-angka text-end">@if ($m['rata'] !== null && $m['rata'] < $m['kkm'])<x-nq.status jenis="danger">{{ $f($m['rata']) }}</x-nq.status>@else{{ $f($m['rata']) }}@endif</td>
                                    <td class="nq-angka text-end">{{ $f($m['min']) }}</td><td class="nq-angka text-end">{{ $f($m['maks']) }}</td>
                                    <td class="nq-angka text-end">{{ AngkaId::persen($m['tuntas_persen']) }}</td><td class="nq-angka text-end">{{ $m['bawah'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <div class="nq-an-grid">
                <x-filament::section heading="Peringatan dini (EWS)">
                    @if ($L['ews'] === [])
                        <x-nq.status jenis="ok">Tidak ada santri berstatus merah/kuning</x-nq.status>
                    @else
                        <div class="nq-tabel-ctn"><table class="nq-tabel">
                            <thead><tr><th>Santri</th><th>Rombel</th><th class="text-end">Rata</th><th>Status</th><th style="min-width: 14rem">Alasan</th></tr></thead>
                            <tbody>
                                @foreach ($L['ews'] as $e)
                                    <tr><td>{{ $e['nama'] }}</td><td>{{ $e['kelas'] }}</td><td class="nq-angka text-end">{{ $f($e['rata']) }}</td>
                                        <td><x-nq.status :jenis="$st[$e['status']][0]">{{ $st[$e['status']][1] }}</x-nq.status></td><td>{{ implode('; ', $e['alasan']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @endif
                </x-filament::section>
                <x-filament::section heading="5 besar rata-rata">
                    <div class="nq-tabel-ctn"><table class="nq-tabel">
                        <thead><tr><th>#</th><th>Santri</th><th>Rombel</th><th class="text-end">Rata</th></tr></thead>
                        <tbody>
                            @foreach ($L['top'] as $i => $t)
                                <tr><td class="nq-angka">{{ $i + 1 }}</td><td>{{ $t['nama'] }}</td><td>{{ $t['kelas'] }}</td><td class="nq-angka text-end">{{ $f($t['rata']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </x-filament::section>
            </div>

            <x-filament::section heading="Profil perkembangan santri" data-nq-tur="analitik-profil">
                @if ($kelas === null)
                    <p class="nq-akd-ket">Pilih satu rombel pada Cakupan untuk melihat profil per santri.</p>
                @else
                    <div class="nq-akd-filter">
                        <label class="nq-akd-label">
                            <span>Santri</span>
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="santriId">
                                    <option value="">— pilih santri —</option>
                                    @foreach ($pilihanSantri as $id => $nama)
                                        <option value="{{ $id }}">{{ $nama }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                        <div class="nq-an-aksi">
                            @if ($urlProfil && $profil)<x-filament::button tag="a" :href="$urlProfil" icon="heroicon-o-printer" color="gray">Cetak profil santri</x-filament::button>@endif
                            @if ($urlProfilKelas)<x-filament::button tag="a" :href="$urlProfilKelas" icon="heroicon-o-printer" color="gray">Cetak profil satu rombel</x-filament::button>@endif
                        </div>
                    </div>
                    @if ($profil)
                        @php $P = $profil; @endphp
                        <section class="nq-kpi">
                            <div class="nq-kpi-kartu"><span class="nq-kpi-label">Rata-rata terakhir</span><strong class="nq-kpi-angka nq-angka">{{ $f($P['kpi']['rata']) }}</strong></div>
                            <div class="nq-kpi-kartu"><span class="nq-kpi-label">Perubahan</span><strong class="nq-kpi-angka nq-angka">{{ $P['kpi']['perubahan'] === null ? '—' : (($P['kpi']['perubahan'] > 0 ? '▲ +' : ($P['kpi']['perubahan'] < 0 ? '▼ ' : '')).$f($P['kpi']['perubahan'])) }}</strong>@if (count($P['semester']) < 2)<span class="nq-kpi-label">Semester pertama</span>@endif</div>
                            <div class="nq-kpi-kartu"><span class="nq-kpi-label">Ketuntasan mapel</span><strong class="nq-kpi-angka nq-angka">{{ AngkaId::persen($P['kpi']['tuntas_persen']) }}</strong></div>
                            <div class="nq-kpi-kartu"><span class="nq-kpi-label">Status EWS</span><x-nq.status :jenis="$st[$P['kpi']['ews']][0]">{{ $st[$P['kpi']['ews']][1] }}</x-nq.status><span class="nq-kpi-label">{{ $P['kpi']['alpa'] }} hari alpa</span></div>
                        </section>
                        <div class="nq-an-grid">
                            <div class="nq-an-grafik">{!! G::garis($P['tren']['label'], [['nama' => 'Santri', 'nilai' => $P['tren']['santri']], ['nama' => 'Rata-rata rombel', 'nilai' => $P['tren']['kelas']]]) !!}</div>
                            <div class="nq-an-grafik nq-an-radar">{!! G::radar($P['radar']['sumbu'], [['nama' => 'Santri', 'nilai' => $P['radar']['santri']], ['nama' => 'Rombel', 'nilai' => $P['radar']['kelas']]]) !!}</div>
                        </div>
                        <div class="nq-tabel-ctn"><table class="nq-tabel">
                            <thead><tr><th>Mapel</th><th class="text-end">KKM</th>@foreach ($P['tabel']['kolom'] as $k)<th class="text-end">{{ $k }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($P['tabel']['baris'] as $b)
                                    <tr><td>{{ $b['nama'] }}</td><td class="nq-angka text-end">{{ $kkm($b['kkm']) }}</td>
                                        @foreach ($b['nilai'] as $v)<td class="nq-angka text-end">@if ($v !== null && $v < $b['kkm'])<x-nq.status jenis="danger">{{ $f($v) }}</x-nq.status>@else{{ $f($v) }}@endif</td>@endforeach</tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @endif
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
