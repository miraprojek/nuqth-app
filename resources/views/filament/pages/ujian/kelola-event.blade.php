<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        {{-- Tahap event: teks + penanda, bukan warna saja. --}}
        <ol class="nq-uj-tahap" aria-label="Tahap event">
            @foreach ($tahap as $t)
                @php $posisi = $t->langkah() <=> $event->status->langkah(); @endphp
                <li @class(['nq-uj-lewat' => $posisi < 0, 'nq-uj-kini' => $posisi === 0]) @if ($posisi === 0) aria-current="step" @endif>
                    <span aria-hidden="true">{{ $posisi < 0 ? '✓' : $loop->iteration }}</span>{{ $t->getLabel() }}
                </li>
            @endforeach
        </ol>

        <div class="nq-uj-bento">
            <x-nq.ringkas-angka label="Peserta" :nilai="$jumlah" :ket="$event->jenis_ujian.' · '.$event->moda_utama->getLabel().' · '.$event->jalur->getLabel()">
                <div class="nq-uj-lencana">
                    <x-nq.status jenis="ok">Layak <span class="nq-angka">{{ $kelayakan['layak'] ?? 0 }}</span></x-nq.status>
                    <x-nq.status jenis="warn">Dispensasi <span class="nq-angka">{{ $kelayakan['dispensasi'] ?? 0 }}</span></x-nq.status>
                    <x-nq.status jenis="danger">Ditangguhkan <span class="nq-angka">{{ $kelayakan['ditangguhkan'] ?? 0 }}</span></x-nq.status>
                </div>
            </x-nq.ringkas-angka>

            @if ($event->moda_utama === \App\Enums\ModaUjian::Lisan)
                <x-nq.ringkas-angka label="Sudah berkelompok" :nilai="$berkelompok.'/'.$jumlah" ket="Kelompok ujian lisan">
                    <x-nq.progres :nilai="$jumlah > 0 ? $berkelompok / $jumlah * 100 : 0" :jenis="$jumlah > 0 && $berkelompok === $jumlah ? 'ok' : 'warn'" label="Peserta yang sudah masuk kelompok" />
                </x-nq.ringkas-angka>
            @else
            <x-nq.ringkas-angka label="Sudah punya kursi" :nilai="$ditempatkan.'/'.$jumlah" :ket="$ruang->count().' ruang · '.$kapasitas.' kursi'">
                <x-nq.progres :nilai="$jumlah > 0 ? $ditempatkan / $jumlah * 100 : 0" :jenis="$jumlah > 0 && $ditempatkan === $jumlah ? 'ok' : 'warn'" label="Peserta yang sudah ditempatkan" />
            </x-nq.ringkas-angka>
            @endif

            <x-nq.ringkas-angka label="Pelaksanaan" :nilai="$event->tanggal_mulai->translatedFormat('d M')" :ket="'s.d. '.$event->tanggal_selesai->translatedFormat('d F Y')">
                <span class="nq-ringkas-ket">{{ $event->unit->nama }} · {{ $event->tahunAjaran->nama }} · Semester {{ $event->semester->getLabel() }}</span>
            </x-nq.ringkas-angka>
        </div>

        @php
            $merahRadar = collect($kesiapan['radar'])->where('tingkat', 'merah')->count();
            $kuningRadar = collect($kesiapan['radar'])->where('tingkat', 'kuning')->count();
        @endphp
        <div class="nq-uj-dua">
            <section class="nq-akd-lembar" aria-label="Kesiapan event" data-nq-tur="ujian-kesiapan">
                <div class="nq-akd-bilah">
                    <strong>Kesiapan <span class="nq-angka">{{ $kesiapan['skor'] }}%</span></strong>
                    <x-nq.status :jenis="$kesiapan['skor'] >= 90 ? 'ok' : ($kesiapan['skor'] >= 60 ? 'warn' : 'danger')">{{ $kesiapan['skor'] >= 90 ? 'Siap' : ($kesiapan['skor'] >= 60 ? 'Hampir siap' : 'Belum siap') }}</x-nq.status>
                </div>
                <x-nq.progres :nilai="$kesiapan['skor']" :jenis="$kesiapan['skor'] >= 90 ? 'ok' : 'warn'" label="Skor kesiapan event" class="nq-uj-kesiapan-batang" />
                <ul class="nq-uj-cek">
                    @foreach ($kesiapan['butir'] as $b)
                        <li>
                            <x-nq.status :jenis="$b['rasio'] >= 1 ? 'ok' : ($b['rasio'] > 0 ? 'warn' : 'netral')">{{ $b['rasio'] >= 1 ? 'Beres' : ($b['rasio'] > 0 ? 'Sebagian' : 'Belum') }}</x-nq.status>
                            <span><strong>{{ $b['label'] }}</strong> <small>{{ $b['ket'] }}</small></span>
                            <span class="nq-angka nq-uj-bobot">{{ $b['bobot'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="nq-akd-lembar" aria-label="Ringkasan radar bentrok">
                <div class="nq-akd-bilah"><strong>Radar bentrok</strong>
                    @if (\App\Filament\Resources\UjianEvent\Pages\JadwalTulisEvent::canAccess(['record' => $event]))
                        <a class="nq-uj-taut" href="{{ \App\Filament\Resources\UjianEvent\UjianEventResource::getUrl('jadwal-tulis', ['record' => $event]) }}">Buka jadwal</a>
                    @endif
                </div>
                <div class="nq-uj-lencana nq-uj-catatan">
                    <x-nq.status :jenis="$merahRadar === 0 ? 'ok' : 'danger'">Merah <span class="nq-angka">{{ $merahRadar }}</span></x-nq.status>
                    <x-nq.status :jenis="$kuningRadar === 0 ? 'ok' : 'warn'">Kuning <span class="nq-angka">{{ $kuningRadar }}</span></x-nq.status>
                </div>
                @foreach (collect($kesiapan['radar'])->take(4) as $t)
                    <p class="nq-uj-catatan"><small>{{ $t['pesan'] }}</small></p>
                @endforeach
            </section>
        </div>

        @if ($agenda->isNotEmpty() || $panitia->isNotEmpty())
            <div class="nq-uj-dua">
                @if ($agenda->isNotEmpty())
                    @php
                        $awal = $agenda->min('mulai')->copy()->min($event->tanggal_mulai);
                        $akhir = $agenda->max('selesai')->copy()->max($event->tanggal_selesai);
                        $rentang = max(1, $awal->diffInDays($akhir) + 1);
                        $posisi = fn ($t) => round($awal->diffInDays($t) / $rentang * 100, 2);
                    @endphp
                    <section class="nq-akd-lembar" aria-label="Timeline persiapan">
                        <div class="nq-akd-bilah"><strong>Timeline persiapan</strong><span class="nq-ringkas-ket">{{ $awal->translatedFormat('d M') }} – {{ $akhir->translatedFormat('d M Y') }}</span></div>
                        <ol class="nq-uj-gantt">
                            @foreach ($agenda as $a)
                                @php $telat = $a->progres < 100 && $a->selesai->lt(today()); @endphp
                                <li>
                                    <span class="nq-uj-gantt-judul"><strong>{{ $a->judul }}</strong> <small>{{ $a->mulai->translatedFormat('d M') }}–{{ $a->selesai->translatedFormat('d M') }}{{ $a->pic ? ' · '.$a->pic->nama() : '' }}</small></span>
                                    <span class="nq-uj-gantt-lajur" aria-hidden="true">
                                        <span @class(['nq-uj-gantt-batang', 'is-telat' => $telat, 'is-beres' => $a->progres >= 100]) style="left: {{ $posisi($a->mulai) }}%; width: {{ max(2, $posisi($a->selesai->copy()->addDay()) - $posisi($a->mulai)) }}%"><i style="width: {{ $a->progres }}%"></i></span>
                                    </span>
                                    @if ($a->progres >= 100)
                                        <x-nq.status jenis="ok">Selesai</x-nq.status>
                                    @elseif ($telat)
                                        <x-nq.status jenis="danger">Terlambat <span class="nq-angka">{{ $a->progres }}%</span></x-nq.status>
                                    @else
                                        <x-nq.status jenis="info"><span class="nq-angka">{{ $a->progres }}%</span></x-nq.status>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif

                @if ($panitia->isNotEmpty())
                    <section class="nq-akd-lembar" aria-label="Panitia">
                        <div class="nq-akd-bilah"><strong>Panitia</strong><span class="nq-ringkas-ket"><span class="nq-angka">{{ $panitia->count() }}</span> orang</span></div>
                        <ul class="nq-uj-panitia">
                            @foreach ($panitia as $p)
                                <li><span><strong>{{ $p->pegawai->nama() }}</strong> <small>{{ $p->seksi }}</small></span><span>{{ $p->jabatan }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        @endif

        @if ($ruang->isNotEmpty())
            <section class="nq-akd-lembar" aria-label="Ruang event">
                <div class="nq-akd-bilah"><strong>Ruang</strong><span class="nq-ringkas-ket">Terisi / kapasitas</span></div>
                <ul class="nq-uj-ruang">
                    @foreach ($ruang as $r)
                        @php $n = $terisi[$r->ruang_id] ?? 0; @endphp
                        <li>
                            <span><strong>{{ $r->ruang->nama }}</strong> <small>{{ $r->baris }} × {{ $r->kolom }}{{ $r->jk_khusus ? ' · khusus '.mb_strtolower($r->jk_khusus->getLabel()) : '' }}</small></span>
                            <span class="nq-angka">{{ $n }}/{{ $r->kapasitas() }}</span>
                            <x-nq.progres :nilai="$n / $r->kapasitas() * 100" :label="'Isi '.$r->ruang->nama" />
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($jadwal->isNotEmpty())
            <section class="nq-akd-lembar" aria-label="Jadwal CBT">
                <div class="nq-akd-bilah"><strong>Jadwal CBT</strong><span class="nq-ringkas-ket"><span class="nq-angka">{{ $jadwal->count() }}</span> jadwal</span></div>
                <ul class="nq-uj-ruang">
                    @foreach ($jadwal as $u)
                        @php $k = \App\Support\Cbt\JendelaSesi::keadaan($u); @endphp
                        <li>
                            <span><a class="nq-uj-taut" href="{{ \App\Filament\Resources\JadwalCbt\JadwalCbtResource::getUrl('kelola', ['record' => $u]) }}">{{ $u->judul }}</a> <small>{{ $u->mapel->nama }} · {{ $u->mulai?->translatedFormat('l, d M H.i') }} · {{ count($u->sesi_json ?? []) }} sesi · {{ $u->peserta_count }} peserta</small></span>
                            <x-nq.status :jenis="['draft' => 'netral', 'mendatang' => 'info', 'berlangsung' => 'warn', 'selesai' => 'ok'][$k->value]">{{ $k->getLabel() }}</x-nq.status>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{ $this->table }}
    </div>
</x-filament-panels::page>
