<x-filament-panels::page>
    <div class="nq-akd nq-uj" wire:poll.15s.visible>
        @if ($tanggalAda->isEmpty())
            <x-nq.empty-state ikon="kalender" judul="Belum ada ruang-sesi">Susun jadwal tulis dan tempatkan peserta lebih dulu.</x-nq.empty-state>
        @else
            <nav class="nq-uj-pil-hari" aria-label="Pilih tanggal">
                @foreach ($tanggalAda as $t)
                    <button type="button" wire:click="$set('tanggal', '{{ $t }}')" @class(['is-aktif' => $t === $pilih]) @if ($t === $pilih) aria-current="date" @endif>
                        {{ \Illuminate\Support\Carbon::parse($t)->translatedFormat('D d M') }}
                    </button>
                @endforeach
            </nav>

            <div class="nq-uj-bento">
                <x-nq.ringkas-angka label="Peserta hadir" :nilai="$total['hadir'].'/'.$total['peserta']">
                    <x-nq.progres :nilai="$total['peserta'] ? $total['hadir'] / $total['peserta'] * 100 : 0" :jenis="$total['hadir'] === $total['peserta'] ? 'ok' : 'warn'" label="Peserta hadir" />
                </x-nq.ringkas-angka>
                <x-nq.ringkas-angka label="Pengawas check-in" :nilai="$total['pengawasHadir'].'/'.$total['pengawas']" />
                <x-nq.ringkas-angka label="Berita acara final" :nilai="$total['ba'].'/'.$total['ruang']" ket="ruang-sesi" />
            </div>

            @foreach ($sesi as $ke => $daftar)
                <section class="nq-akd-lembar" aria-label="Sesi {{ $ke }}" data-nq-tur="ujian-hari-h">
                    <div class="nq-akd-bilah">
                        <strong>Sesi {{ $ke }} <small class="nq-angka">{{ $daftar->first()['rs']->mulai->format('H.i') }}–{{ $daftar->max(fn ($u) => $u['rs']->selesai)->format('H.i') }}</small></strong>
                        <span class="nq-ringkas-ket">Cadangan: {{ ($cadangan[$ke] ?? collect())->map(fn ($c) => $c->pegawai->nama().($c->hadir_pada ? ' ✓' : ''))->join(', ') ?: '—' }}</span>
                    </div>
                    <div class="nq-uj-ubin-daftar">
                        @foreach ($daftar as $u)
                            @php $r = $u['rs']; $k = $u['rekap']; $h = $k['hadir'] + $k['terlambat']; @endphp
                            <article class="nq-uj-ubin" wire:key="rs-{{ $r->id }}">
                                <header>
                                    <strong>{{ $r->ruang->nama }}</strong>
                                    @if ($r->ba_final_pada)
                                        <x-nq.status jenis="ok">BA final</x-nq.status>
                                    @elseif ($r->ttd_path)
                                        <x-nq.status jenis="info">BA ditandatangani</x-nq.status>
                                    @else
                                        <x-nq.status jenis="netral">BA belum</x-nq.status>
                                    @endif
                                </header>
                                <p class="nq-uj-ubin-angka"><span class="nq-angka">{{ $h }}/{{ $k['total'] }}</span> hadir
                                    @if ($k['terlambat'])<small>· {{ $k['terlambat'] }} terlambat</small>@endif
                                    @if ($k['absen'])<small>· {{ $k['absen'] }} absen</small>@endif
                                </p>
                                <x-nq.progres :nilai="$k['total'] ? $h / $k['total'] * 100 : 0" :jenis="$k['belum'] === 0 ? 'ok' : 'warn'" :label="'Hadir '.$r->ruang->nama" />
                                <ul class="nq-uj-ubin-rincian">
                                    <li>
                                        @forelse ($r->pengawas as $p)
                                            <span>{{ $p->pegawai->nama() }}</span>
                                            @if ($p->hadir_pada)<x-nq.status jenis="ok">{{ $p->hadir_pada->format('H.i') }}</x-nq.status>@else<x-nq.status jenis="warn">Belum</x-nq.status>@endif
                                        @empty
                                            <x-nq.status jenis="danger">Tanpa pengawas</x-nq.status>
                                        @endforelse
                                    </li>
                                    @foreach ($u['amplop'] as $a)
                                        <li><span>Amplop {{ $a->kode }}</span><x-nq.status :jenis="$a->posisi->lencana()">{{ $a->posisi->getLabel() }}</x-nq.status></li>
                                    @endforeach
                                    @if ($r->insiden_count)
                                        <li><x-nq.status jenis="danger">{{ $r->insiden_count }} insiden terbuka</x-nq.status></li>
                                    @endif
                                </ul>
                                <footer class="nq-uj-kartu-aksi">
                                    <a href="{{ route('tugas-ujian.ruang', $r->id) }}" target="_blank" rel="noopener">Mode Pengawas</a>
                                    @if ($u['ttd'])<a href="{{ $u['ttd'] }}" target="_blank" rel="noopener">Tanda tangan</a>@endif
                                </footer>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        @endif

        <div class="nq-uj-jadwal-tata">
            <section class="nq-akd-lembar" aria-label="Ujian susulan">
                <div class="nq-akd-bilah"><strong>Susulan</strong><span class="nq-ringkas-ket">Peserta izin, sakit, atau alpa</span></div>
                @if ($susulan->isEmpty())
                    <p class="nq-uj-catatan">Belum ada peserta yang perlu susulan.</p>
                @else
                    <table class="nq-uj-tabel">
                        <thead><tr><th scope="col">Peserta</th><th scope="col">Mapel</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Aksi</span></th></tr></thead>
                        <tbody>
                            @foreach ($susulan as $s)
                                <tr wire:key="sus-{{ $s->id }}">
                                    <td>{{ $s->peserta->santri->nama }}<small>{{ $s->peserta->kelas->nama }}@if ($s->susulan_status !== 'selesai') · {{ $s->kehadiran->getLabel() }}@endif</small></td>
                                    <td>{{ $s->jadwal->mapel->nama }}<small>{{ $s->jadwal->mulai->translatedFormat('D d M') }}</small></td>
                                    <td>
                                        @switch ($s->susulan_status)
                                            @case ('dijadwalkan')<x-nq.status jenis="info">{{ $s->susulan_mulai->translatedFormat('D d M H.i') }}</x-nq.status><small>{{ $s->susulanRuang?->nama }}</small>@break
                                            @case ('selesai')<x-nq.status jenis="ok">Selesai</x-nq.status>@break
                                            @case ('batal')<x-nq.status jenis="netral">Batal</x-nq.status>@break
                                            @default<x-nq.status jenis="warn">Belum dijadwalkan</x-nq.status>
                                        @endswitch
                                    </td>
                                    <td class="nq-uj-kartu-aksi">
                                        @if ($terbuka && $s->susulan_status !== 'selesai')
                                            <button type="button" wire:click="mountAction('susulan', { id: {{ $s->id }} })">{{ $s->susulan_status === 'dijadwalkan' ? 'Ubah' : 'Jadwalkan' }}</button>
                                            @if ($s->susulan_status === 'dijadwalkan')
                                                <button type="button" wire:click="statusSusulan({{ $s->id }}, 'selesai')">Selesai</button>
                                                <button type="button" wire:click="statusSusulan({{ $s->id }}, 'batal')">Batal</button>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <aside class="nq-akd-lembar" aria-label="Insiden">
                <div class="nq-akd-bilah"><strong>Insiden</strong><span class="nq-ringkas-ket nq-angka">{{ $insiden->where('selesai', false)->count() }} terbuka</span></div>
                <ul class="nq-uj-temuan">
                    @forelse ($insiden as $i)
                        <li wire:key="ins-{{ $i->id }}">
                            <span class="nq-uj-lencana">
                                <x-nq.status :jenis="['ringan' => 'info', 'sedang' => 'warn', 'berat' => 'danger'][$i->tingkat->value]">{{ $i->jenis->getLabel() }} · {{ $i->tingkat->getLabel() }}</x-nq.status>
                                @if ($i->selesai)<x-nq.status jenis="ok">Selesai</x-nq.status>@endif
                            </span>
                            <small>{{ $i->pada->translatedFormat('D d M H.i') }} · {{ $i->ruangSesi?->ruang->nama ?? 'Event' }}@if ($i->peserta) · {{ $i->peserta->santri->nama }}@endif</small>
                            <span>{{ $i->kronologi }}</span>
                            @if ($i->tindakan)<small>Tindakan: {{ $i->tindakan }}</small>@endif
                            @if ($terbuka)<button type="button" class="nq-uj-taut" wire:click="mountAction('tindak', { id: {{ $i->id }} })">Tindak lanjut</button>@endif
                        </li>
                    @empty
                        <li><small>Belum ada insiden.</small></li>
                    @endforelse
                </ul>
            </aside>
        </div>
    </div>
</x-filament-panels::page>
