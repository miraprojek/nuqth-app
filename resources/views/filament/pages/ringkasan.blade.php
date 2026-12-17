<x-filament-panels::page>
    {{-- Ringkasan UI v2 (SPEC v1.3 §15A.5, D-113).
         Desktop ≥ 768 px: sapaan langsung di kanvas terang + bento putih asimetris (satu KPI unggulan bergradien zamrud).
         HP < 768 px: [data-nq-beranda] menjadi header gelap melengkung (sapaan, pil peran, skor besar, kapsul aksi),
         lalu Akses Cepat 4×2, kartu sorotan Rapor Mutu, dan "Yang Perlu Anda Kerjakan". Semua dari markup yang sama. --}}
    <div class="nq nq-dasbor nq-bento" data-nq-showcase>
        <section class="nq-sapa" data-nq-beranda aria-labelledby="nq-sapa-nama" data-nq-muncul style="--i:0" data-nq-tur="ringkasan-sapaan">
            <div class="nq-sapa-latar" wire:ignore aria-hidden="true"><canvas data-nq-latar data-nq-kepadatan="0.45"></canvas></div>

            <div class="nq-sapa-identitas">
                <img class="nq-sapa-avatar" src="{{ $sapaan['avatar'] }}" alt="" width="44" height="44" loading="lazy">
                <div class="nq-sapa-teks">
                    <p class="nq-sapa-salam">Ahlan wa Sahlan,</p>
                    <h2 class="nq-sapa-nama" id="nq-sapa-nama">{{ $sapaan['nama'] }}</h2>
                </div>
                @if ($sapaan['peran'])
                    <span class="nq-sapa-peran">{{ $sapaan['peran'] }}</span>
                @endif
            </div>

            <p class="nq-sapa-meta">
                <span>{{ $sapaan['pondok'] }}</span>
                <span class="nq-angka">{{ $sapaan['tanggal'] }}</span>
                @if ($sapaan['tahunAjaran'])
                    <span class="nq-angka">TA {{ $sapaan['tahunAjaran'] }}</span>
                @endif
            </p>

            {{-- Metrik utama header HP (disembunyikan ≥ 768 px; di desktop angka ini ada di kartu bento). --}}
            <div class="nq-sapa-skor">
                @if ($rapor)
                    <span class="nq-sapa-skor-label">Skor kesehatan pondok</span>
                    <div class="nq-sapa-skor-baris">
                        <strong class="nq-sapa-skor-angka nq-angka">{{ $rapor->skor ?? '—' }}</strong><span class="nq-sapa-skor-dari nq-angka">/100</span>
                        @if ($rapor->kategori())
                            <x-nq.status :jenis="$rapor->kategori()->jenis()">{{ $rapor->kategori()->getLabel() }}</x-nq.status>
                        @endif
                    </div>
                    <div class="nq-sapa-aksi">
                        @if ($this->perbaruiSkorAction->isVisible())
                            {{ $this->perbaruiSkorAction }}
                        @endif
                        @if ($urlRapor)
                            <a href="{{ $urlRapor }}" wire:navigate class="nq-pil-kaca">Lihat rapor</a>
                        @endif
                    </div>
                @else
                    <span class="nq-sapa-skor-label">Pekerjaan menunggu</span>
                    <div class="nq-sapa-skor-baris">
                        <strong class="nq-sapa-skor-angka nq-angka">{{ count($adaKerja) }}</strong>
                        <x-nq.status :jenis="$lampuKerja->jenis()">{{ $adaKerja === [] ? 'Semua beres' : 'antrean' }}</x-nq.status>
                    </div>
                @endif
            </div>
        </section>

        @if ($tawaranTur)
            <x-nq.tawaran-tur :skenario="$tawaranTur" :judul="\App\Support\Tur\RegistriTur::semua()[$tawaranTur]['ringkas']" />
        @endif

        @livewire(\App\Filament\Widgets\RingkasanHero::class)

        {{-- Kartu sorotan gelap mini (HP saja): pintu masuk Rapor Mutu 8 bidang. --}}
        @if ($rapor && $urlRapor)
            <a href="{{ $urlRapor }}" wire:navigate class="nq-sorotan" data-nq-muncul style="--i:3">
                <span class="nq-sorotan-ikon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><g transform="translate(12 12)"><rect x="-6" y="-6" width="12" height="12"/><rect x="-6" y="-6" width="12" height="12" transform="rotate(45)"/></g></svg></span>
                <span class="nq-sorotan-teks">
                    <strong>Rapor Mutu · 8 bidang</strong>
                    <small class="nq-angka">{{ $rapor->bidangCukup }}/8 bidang cukup data</small>
                </span>
                <span class="nq-sorotan-pil">Buka</span>
            </a>
        @endif

        {{-- Skor Kesehatan Pondok (mutu.view): kartu putih dengan cincin + pil Perbarui & Lihat rapor. --}}
        @if ($rapor)
            <section class="nq-bento-skor nq-ubin" data-nq-muncul style="--i:1">
                @include('filament.mutu.skor-kesehatan', ['rapor' => $rapor, 'urlRapor' => $urlRapor, 'urlKesiapan' => $urlKesiapan, 'perbarui' => $this->perbaruiSkorAction])
            </section>
        @endif

        @if ($identitasKurang !== [])
            <div class="nq-bento-penuh">@include('filament.banner-identitas', ['kurang' => $identitasKurang, 'url' => \App\Filament\Pages\PengaturanPondok::canAccess() ? \App\Filament\Pages\PengaturanPondok::getUrl() : null])</div>
        @endif

        {{-- Yang Perlu Anda Kerjakan (§8.3): lampu bersimbol + teks, jumlah tabular, tautan langsung. --}}
        @if ($kerja !== [])
            <section class="nq-kerja nq-ubin" aria-labelledby="judul-kerja" data-testid="kerja" data-nq-tur="ringkasan-kerja">
                <header class="nq-bagian-kepala">
                    <h2 id="judul-kerja">Yang Perlu Anda Kerjakan</h2>
                    <x-nq.status :jenis="$lampuKerja->jenis()">{{ $adaKerja === [] ? 'Semua beres' : count($adaKerja).' antrean menunggu' }}</x-nq.status>
                </header>
                @if ($adaKerja === [])
                    <x-nq.empty-state judul="Tidak ada pekerjaan tertunda" ikon="centang">Semua antrean Anda kosong. Daftar ini diperbarui otomatis saat ada data baru.</x-nq.empty-state>
                @else
                    <ul class="nq-kerja-daftar">
                        @foreach ($adaKerja as $h)
                            <li @class(['nq-kerja-item', 'nq-kerja-'.$h->lampu->value, 'nq-kerja-ai' => $h->aksenAi()]) wire:key="kerja-{{ $h->key }}">
                                <x-nq.status :jenis="$h->lampu->jenis()">{{ $h->lampu === \App\Enums\Lampu::Merah ? 'Penting' : 'Perlu perhatian' }}</x-nq.status>
                                <span class="nq-kerja-judul">{{ $h->title }}</span>
                                <strong class="nq-kerja-jumlah nq-angka">{{ number_format($h->jumlah, 0, ',', '.') }}</strong>
                                @if ($h->url)
                                    <x-filament::link :href="$h->url" icon="heroicon-m-arrow-right" icon-position="after" size="sm">Buka</x-filament::link>
                                @else
                                    <span></span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        {{-- Fase 12: pengajuan R2 AI agent yang menunggu keputusan pengguna ini (D-127). --}}
        @if ($agent !== null)
            <section class="nq-kartu-agent nq-ubin" aria-labelledby="judul-agent" data-testid="kartu-agent" data-nq-tur="ringkasan-agent">
                <header class="nq-bagian-kepala">
                    <h2 id="judul-agent">Persetujuan AI Agent</h2>
                    @if ($agent['jumlah'] > 0)
                        <x-nq.risiko risiko="R2" />
                    @else
                        <x-nq.status jenis="ok">Tidak ada</x-nq.status>
                    @endif
                </header>
                @if ($agent['jumlah'] === 0)
                    <p class="nq-redup">Tidak ada tindakan agent yang menunggu persetujuan Anda.</p>
                @else
                    <p><strong class="nq-angka">{{ number_format($agent['jumlah'], 0, ',', '.') }}</strong> pengajuan menunggu keputusan Anda.</p>
                    <ul>
                        @foreach ($agent['teratas'] as $a)
                            <li wire:key="agent-{{ $a->id }}">
                                <span>{{ $a->ringkasan }}</span>
                                <small class="nq-redup nq-angka">{{ (int) now()->diffInHours($a->kedaluwarsa_pada, true) }} jam lagi</small>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div><x-filament::button tag="a" :href="$agent['url']" size="sm" icon="heroicon-m-arrow-right" icon-position="after">Tinjau antrean</x-filament::button></div>
            </section>
        @endif

        {{-- 8 bidang Rapor Pondok: muncul bertahap saat terlihat (Motion inView). --}}
        @if ($rapor)
            <section class="nq-seksi nq-bento-penuh nq-bento-bidang" aria-labelledby="judul-bidang">
                <header class="nq-bagian-kepala"><h2 id="judul-bidang">Delapan bidang mutu</h2></header>
                <div class="nq-bidang-grid" data-nq-tampak>
                    @foreach ($rapor->indikator as $i)
                        <div>@include('filament.mutu.kartu-bidang', ['i' => $i])</div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Kartu angka utama: kartu pertama = satu-satunya KPI unggulan (--nq-sorot); sisanya putih. --}}
        @if ($data['kartu'] !== [])
            <section class="nq-kpi nq-bento-kpi" aria-label="Angka utama" data-testid="kartu-angka" data-nq-tur="ringkasan-kpi">
                @foreach ($data['kartu'] as $k)
                    <div class="nq-kpi-kartu" wire:key="kpi-{{ $k['kunci'] }}">
                        <span class="nq-kpi-label">{{ $k['label'] }}</span>
                        <strong class="nq-kpi-angka nq-angka">{{ $k['nilai'] }}</strong>
                        <span class="nq-kpi-ket">{{ $k['ket'] }}</span>
                        @if ($k['url'])
                            <x-filament::link :href="$k['url']" size="sm" icon="heroicon-m-arrow-right" icon-position="after">Rincian</x-filament::link>
                        @endif
                    </div>
                @endforeach
                @if ($data['santri_per_unit'] !== [])
                    <div class="nq-kpi-kartu">
                        <span class="nq-kpi-label">{{ istilah('santri') }} aktif per unit</span>
                        <ul class="nq-kpi-unit">
                            @foreach ($data['santri_per_unit'] as $u)
                                <li><span>{{ $u['unit'] }}</span><strong class="nq-angka">{{ number_format($u['jumlah'], 0, ',', '.') }}</strong></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>
        @endif

        {{-- Grafik kehadiran 14 hari: batang kapsul (hijau = zamrud cerah, lainnya Obsidian), label persen + simbol,
             garis rata-rata putus-putus (--rata). Informasi tidak bergantung warna. --}}
        @if ($data['grafik'] !== null)
            <x-filament::section class="nq-bento-grafik" heading="Kehadiran 14 hari terakhir" :description="$data['grafik']['cukup'] ? 'Hijau ≥ 90%, kuning 80–89%, merah < 80%. Rata-rata '.number_format((float) $data['grafik']['rata'], 1, ',', '.').'%.' : null">
                @if ($data['grafik']['cukup'])
                    <ol class="nq-grafik" aria-label="Persentase kehadiran per hari" data-testid="grafik-kehadiran" data-nq-grafik style="--rata: {{ round(((float) $data['grafik']['rata']) * 0.08, 2) }}rem">
                        @foreach ($data['grafik']['hari'] as $h)
                            @php $l = $h['lampu'] ? \App\Enums\Lampu::from($h['lampu']) : null; @endphp
                            <li class="nq-grafik-hari {{ $l ? 'nq-grafik-'.$l->value : 'nq-grafik-kosong' }}" title="{{ $h['label'] }}: {{ $h['persen'] === null ? 'tidak ada data' : number_format($h['persen'], 1, ',', '.').'%' }}">
                                <span class="nq-grafik-nilai nq-angka">{{ $h['persen'] === null ? '–' : ($l?->simbol().' '.number_format($h['persen'], 0, ',', '.')) }}</span>
                                <span class="nq-grafik-batang" style="height: {{ round(($h['persen'] ?? 0) * 0.08, 2) }}rem"></span>
                                <span class="nq-grafik-tanggal">{{ $h['label'] }}</span>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-nq.empty-state judul="Grafik belum tampil" ikon="centang">Grafik kehadiran muncul setelah absensi harian tercatat minimal 3 hari dalam 14 hari terakhir.</x-nq.empty-state>
                @endif
            </x-filament::section>
        @endif

        <div class="nq-dasbor-dua nq-bento-samping">
            @if ($data['antrean'] !== [])
                <x-filament::section heading="Antrean kerja" description="Pengajuan terbaru yang menunggu tindakan Anda.">
                    <ul class="nq-antrean" data-testid="antrean">
                        @foreach ($data['antrean'] as $a)
                            <li><a href="{{ $a['url'] }}" wire:navigate><span class="nq-antrean-judul">{{ $a['judul'] }}</span><small>{{ $a['ket'] }} · {{ $a['waktu'] }}</small></a></li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endif

            @if ($data['survei'] !== [])
                <x-filament::section heading="Survei berjalan">
                    <ul class="nq-antrean">
                        @foreach ($data['survei'] as $s)
                            <li>
                                @if ($s['url'])<a href="{{ $s['url'] }}" wire:navigate>@else<div>@endif
                                    <span class="nq-antrean-judul">{{ $s['judul'] }}</span>
                                    <small><span class="nq-angka">{{ $s['respon'] }}</span> respons{{ $s['selesai'] ? ' · ditutup '.$s['selesai'] : '' }}</small>
                                @if ($s['url'])</a>@else</div>@endif
                            </li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endif
        </div>

        {{-- Ustadz: sesi hari ini. --}}
        @if ($data['ustadz'] !== null)
            <x-filament::section class="nq-bento-penuh" :heading="'Mengajar hari ini'" :description="$data['ustadz']['nilai_draf'] > 0 ? $data['ustadz']['nilai_draf'].' mapel semester ini belum final nilainya.' : 'Semua nilai mapel Anda sudah final.'">
                <div data-testid="dasbor-ustadz">
                    @if ($data['ustadz']['sesi'] === [])
                        <x-nq.empty-state judul="Tidak ada sesi mengajar hari ini" ikon="centang">Jadwal dan tugas pengganti Anda tampil di sini.</x-nq.empty-state>
                    @else
                        <ul class="nq-sesi">
                            @foreach ($data['ustadz']['sesi'] as $s)
                                <li>
                                    <span class="nq-angka nq-sesi-jam">{{ $s['jam'] }}</span>
                                    <span>{{ $s['kelas'] }} · {{ $s['mapel'] }}@if ($s['pengganti']) <x-nq.status jenis="info">Pengganti</x-nq.status>@endif</span>
                                    @if ($s['digantikan'])
                                        <x-nq.status jenis="netral">Digantikan</x-nq.status>
                                    @else
                                        <x-nq.status :jenis="$s['absen'] ? 'ok' : 'warn'">{{ $s['absen'] ? 'Diabsen' : 'Belum absen' }}</x-nq.status>
                                        <x-nq.status :jenis="$s['jurnal'] ? 'ok' : 'warn'">{{ $s['jurnal'] ? 'Jurnal' : 'Jurnal kosong' }}</x-nq.status>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </x-filament::section>
        @endif

        {{-- Wali kelas. --}}
        @if ($data['wali_kelas'] !== [])
            <x-filament::section class="nq-bento-penuh" heading="Kelas perwalian">
                <div class="nq-peran-grid" data-testid="dasbor-wali-kelas">
                    @foreach ($data['wali_kelas'] as $k)
                        <div class="nq-peran-kartu">
                            <h4>{{ $k['kelas'] }} <small class="nq-angka">{{ $k['santri'] }} {{ mb_strtolower(istilah('santri')) }}</small></h4>
                            <x-nq.status :jenis="$k['absen_hari_ini'] ? 'ok' : 'danger'">{{ $k['absen_hari_ini'] ? 'Sudah diabsen hari ini' : 'Belum diabsen hari ini' }}</x-nq.status>
                            <dl>
                                <div><dt>Kehadiran 30 hari</dt><dd class="nq-angka">{{ $k['kehadiran_30'] === null ? '—' : number_format($k['kehadiran_30'], 1, ',', '.').'%' }}</dd></div>
                                <div><dt>Alpa ≥ 3 kali</dt><dd class="nq-angka">{{ $k['sering_alpa'] }}</dd></div>
                                <div><dt>Sedang izin keluar</dt><dd class="nq-angka">{{ $k['izin_aktif'] }}</dd></div>
                            </dl>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        {{-- Musyrif. --}}
        @if ($data['musyrif'] !== [])
            <x-filament::section class="nq-bento-penuh" heading="Kamar binaan">
                <div class="nq-peran-grid" data-testid="dasbor-musyrif">
                    @foreach ($data['musyrif'] as $k)
                        <div class="nq-peran-kartu">
                            <h4>{{ $k['kamar'] }} <small class="nq-angka">{{ $k['penghuni'] }} penghuni</small></h4>
                            <x-nq.status :jenis="$k['presensi_subuh'] ? 'ok' : 'warn'">{{ $k['presensi_subuh'] ? 'Presensi subuh' : 'Presensi subuh belum' }}</x-nq.status>
                            <x-nq.status :jenis="$k['presensi_malam'] ? 'ok' : 'warn'">{{ $k['presensi_malam'] ? 'Presensi malam' : 'Presensi malam belum' }}</x-nq.status>
                            <dl><div><dt>Sedang izin keluar</dt><dd class="nq-angka">{{ $k['izin_keluar'] }}</dd></div></dl>
                            <x-filament::link :href="$k['url']" size="sm" icon="heroicon-m-arrow-right" icon-position="after">Presensi asrama</x-filament::link>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        {{-- Bendahara. --}}
        @if ($data['bendahara'] !== null)
            <x-filament::section class="nq-bento-penuh" heading="Keuangan hari ini">
                <div class="nq-kpi" data-testid="dasbor-bendahara">
                    <div class="nq-kpi-kartu"><span class="nq-kpi-label">Penerimaan hari ini</span><strong class="nq-kpi-angka nq-angka nq-ku-uang">{{ $data['bendahara']['hari_ini'] }}</strong></div>
                    <div class="nq-kpi-kartu"><span class="nq-kpi-label">Penerimaan bulan ini</span><strong class="nq-kpi-angka nq-angka nq-ku-uang">{{ $data['bendahara']['bulan_ini'] }}</strong></div>
                    <div class="nq-kpi-kartu"><span class="nq-kpi-label">Piutang lewat jatuh tempo</span><strong class="nq-kpi-angka nq-angka nq-ku-uang">{{ $data['bendahara']['piutang'] }}</strong><span class="nq-kpi-ket"><span class="nq-angka">{{ $data['bendahara']['piutang_tagihan'] }}</span> tagihan</span></div>
                    <div class="nq-kpi-kartu"><span class="nq-kpi-label">Papan Kendali</span><x-filament::link :href="$data['bendahara']['url']" icon="heroicon-m-shield-check">Periksa integritas pembukuan</x-filament::link></div>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
