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

            <x-nq.ringkas-angka label="Sudah punya kursi" :nilai="$ditempatkan.'/'.$jumlah" :ket="$ruang->count().' ruang · '.$kapasitas.' kursi'">
                <x-nq.progres :nilai="$jumlah > 0 ? $ditempatkan / $jumlah * 100 : 0" :jenis="$jumlah > 0 && $ditempatkan === $jumlah ? 'ok' : 'warn'" label="Peserta yang sudah ditempatkan" />
            </x-nq.ringkas-angka>

            <x-nq.ringkas-angka label="Pelaksanaan" :nilai="$event->tanggal_mulai->translatedFormat('d M')" :ket="'s.d. '.$event->tanggal_selesai->translatedFormat('d F Y')">
                <span class="nq-ringkas-ket">{{ $event->unit->nama }} · {{ $event->tahunAjaran->nama }} · Semester {{ $event->semester->getLabel() }}</span>
            </x-nq.ringkas-angka>
        </div>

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
