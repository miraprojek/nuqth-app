<x-filament-panels::page>
    <div class="nq-akd" @if ($sedangCetak) wire:poll.3s @endif>
        <x-filament::section>
            <div class="nq-akd-filter">
                <label class="nq-akd-label">
                    <span>Kelas</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="kelasId">
                            <option value="">— pilih kelas —</option>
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
                            @foreach ($semesterPilihan as $v => $l)
                                <option value="{{ $v }}">{{ $l }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>
        </x-filament::section>

        @if ($rekap === null)
            <x-nq.empty-state ikon="kosong" judul="Pilih kelas">{{ $pilihanKelas === [] ? 'Anda belum menjadi wali kelas di tahun ajaran aktif.' : 'Rapor, legger dan status cetak tampil per kelas.' }}</x-nq.empty-state>
        @else
            {{-- Status cetak antrean --}}
            @if ($cetak)
                <div class="nq-akd-lembar">
                    <div class="nq-akd-bilah">
                        <div class="nq-akd-info">
                            <strong>Cetak PDF terakhir</strong>
                            <span>{{ $cetak->created_at?->translatedFormat('d M Y H:i') }}</span>
                            @if ($cetak->jumlah)<span><span class="nq-angka">{{ $cetak->jumlah }}</span> rapor</span>@endif
                            @if ($cetak->durasi_ms)<span>durasi <span class="nq-angka">{{ number_format($cetak->durasi_ms / 1000, 1, ',', '.') }}</span> detik</span>@endif
                        </div>
                        <div style="display:flex; gap:.5rem; align-items:center">
                            @switch($cetak->status)
                                @case(\App\Enums\StatusCetak::Selesai)
                                    <x-nq.status jenis="ok">Selesai</x-nq.status>
                                    <x-filament::button tag="a" size="sm" icon="heroicon-m-arrow-down-tray" target="_blank"
                                        href="{{ route('filament.admin.akademik.rapor-cetak', ['raporCetak' => $cetak->id]) }}">Unduh PDF</x-filament::button>
                                    @break
                                @case(\App\Enums\StatusCetak::Gagal)
                                    <x-nq.status jenis="danger" title="{{ $cetak->galat }}">Gagal — coba cetak ulang</x-nq.status>
                                    @break
                                @default
                                    <x-nq.status jenis="info"><span class="nq-akd-titik" aria-hidden="true"></span> {{ $cetak->status->getLabel() }}…</x-nq.status>
                            @endswitch
                        </div>
                    </div>
                </div>
            @endif

            @if (! $rekap['semua_final'])
                <div class="nq-akd-lembar" style="padding:.75rem 1rem; background:var(--status-warn-bg); border-color:var(--status-warn); color:var(--status-warn-ink)">
                    ⚠ Sebagian nilai mapel belum final. Rapor masih berupa draf (bertanda DRAF saat dicetak) dan belum bisa difinalkan.
                    <ul style="margin-top:.25rem; padding-left:1.25rem; list-style:disc">
                        @foreach ($rekap['mapel'] as $m)
                            @unless ($m['final'])
                                <li>{{ $m['nama'] }} @if ($m['pengampu'])— {{ $m['pengampu'] }}@endif</li>
                            @endunless
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="nq-akd-lembar">
                <div class="nq-akd-bilah">
                    <div class="nq-akd-info">
                        <strong>{{ $rekap['kelas']->nama }} · {{ $rekap['tahun_ajaran']?->nama }} · Semester {{ $rekap['semester']->getLabel() }}</strong>
                        <x-nq.rumpun :nilai="$rekap['kelas']->tipe_rombel" />
                        <span>Template {{ $rekap['pengaturan']->template->getLabel() }}</span>
                        <span><span class="nq-angka">{{ count($rekap['mapel']) }}</span> mapel</span>
                    </div>
                </div>
                @if ($rekap['santri'] === [])
                    <x-nq.empty-state ikon="orang" judul="Belum ada {{ mb_strtolower(istilah('santri')) }}">Kelas ini belum memiliki anggota.</x-nq.empty-state>
                @else
                    <div class="nq-akd-gulir">
                        <table class="nq-akd-tabel-biasa">
                            <thead>
                                <tr>
                                    <th class="nq-akd-num">Rank</th>
                                    <th>{{ istilah('santri') }}</th>
                                    <th class="nq-akd-num">Rata-rata</th>
                                    @if ($adaUmum)<th class="nq-akd-num" title="Dari rombel formal (baca-saja)">Rata-rata umum</th>@endif
                                    <th>Ketuntasan</th>
                                    <th class="nq-akd-num" title="Sakit / Izin / Alpa">S/I/A</th>
                                    <th>Sikap</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rekap['santri'] as $s)
                                    @php $r = $rapor->get($s['santri_id']); $st = $statusRapor($r); @endphp
                                    <tr wire:key="rapor-{{ $s['santri_id'] }}">
                                        <td class="nq-akd-num nq-angka">{{ $s['peringkat'] ?? '—' }}</td>
                                        <td>{{ $s['nama'] }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $s['nis'] }}</span></td>
                                        <td class="nq-akd-num nq-angka"><strong>{{ $s['rata'] === null ? '—' : number_format($s['rata'], 2, ',', '.') }}</strong></td>
                                        @if ($adaUmum)
                                            <td class="nq-akd-num nq-angka">{{ $s['rata_umum'] === null ? '—' : number_format($s['rata_umum'], 2, ',', '.') }}@if ($s['umum'] !== [])<br><span style="color:var(--nuqth-ink-muted); font-size:var(--nq-teks-xs)">{{ $s['umum'][0]['rombel'] }}{{ in_array(false, array_column($s['umum'], 'final'), true) ? ' · belum final' : '' }}</span>@endif</td>
                                        @endif
                                        <td>
                                            @if ($s['rata'] === null)
                                                <x-nq.status jenis="netral">Belum dinilai</x-nq.status>
                                            @elseif ($s['tuntas_semua'])
                                                <x-nq.status jenis="ok">Tuntas semua</x-nq.status>
                                            @else
                                                <x-nq.status jenis="danger">Ada belum tuntas</x-nq.status>
                                            @endif
                                        </td>
                                        <td class="nq-akd-num nq-angka">{{ $s['kehadiran']['sakit'] }}/{{ $s['kehadiran']['izin'] }}/{{ $s['kehadiran']['alpa'] }}</td>
                                        <td>{{ $r?->predikat_sikap?->getLabel() ?? '—' }}</td>
                                        <td>
                                            @switch($st)
                                                @case(\App\Enums\StatusRapor::Terbit) <x-nq.status jenis="ok">Terbit</x-nq.status> @break
                                                @case(\App\Enums\StatusRapor::Final) <x-nq.status jenis="toska">Final</x-nq.status> @break
                                                @default <x-nq.status jenis="netral">Draf</x-nq.status>
                                            @endswitch
                                        </td>
                                        <td style="white-space:nowrap; text-align:right">
                                            @if ($bolehCatatan && $st === \App\Enums\StatusRapor::Draft)
                                                {{ ($this->catatanAction)(['santri' => $s['santri_id'], 'nama' => $s['nama']]) }}
                                            @endif
                                            <a class="fi-link" style="margin-left:.75rem; color:var(--nuqth-primary); font-weight:600" target="_blank"
                                                href="{{ route('filament.admin.akademik.rapor', ['kelas' => $rekap['kelas']->id, 'semester' => $rekap['semester']->value, 'santri' => $s['santri_id']]) }}">PDF</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($adaUmum)<p class="nq-akd-bantuan">Mapel umum dibaca dari rombel formal masing-masing {{ mb_strtolower(istilah('santri')) }}, tidak diinput ulang di sini, dan tidak ikut menghitung rata-rata maupun peringkat pondok.</p>@endif
                <p class="nq-akd-bantuan">Alur: wali kelas mengisi catatan & sikap → Finalkan rapor (isi dibekukan) → kurikulum/admin Terbitkan (bernomor, permanen) → Cetak PDF kelas diproses di antrean.</p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
