<x-filament-panels::page>

    <div class="nq">
        @if (\App\Filament\Pages\AbsenWajahSaya::canAccess())
            <a class="nq-kartu" href="{{ \App\Filament\Pages\AbsenWajahSaya::getUrl() }}" wire:navigate style="margin-bottom:.75rem; display:block">
                <div class="nq-kartu-atas">
                    <div class="nq-judul">📷 Absen masuk/pulang</div>
                    <span class="nq-lencana nq-l-biru">Wajah & lokasi</span>
                </div>
                <div class="nq-redup">Absen kehadiran Anda sendiri dari HP.</div>
            </a>
        @endif

        @if ($bukanPegawai && $pilihanKelas === [])
            <x-nq.empty-state ikon="orang" judul="Belum terhubung ke data pegawai">Akun ini belum terhubung ke data pegawai, sehingga belum punya jadwal mengajar. Hubungi admin.</x-nq.empty-state>
        @endif

        @if ($sesi->isNotEmpty() || ! $bukanPegawai)
            <div class="nq-bagian">Sesi mengajar hari ini</div>
            @forelse ($sesi as $s)
                @php
                    $j = $s['jadwal'];
                    $lengkap = $s['jumlah_santri'] > 0 && $s['tercatat'] >= $s['jumlah_santri'];
                @endphp
                <div class="nq-daftar" style="margin-bottom:.75rem">
                    @if ($s['libur'])
                        <div class="nq-kartu" style="opacity:.7">
                            <div class="nq-kartu-atas">
                                <span class="nq-jam">{{ substr($j->jamPelajaran->mulai, 0, 5) }}–{{ substr($j->jamPelajaran->selesai, 0, 5) }}</span>
                                <span class="nq-lencana nq-l-abu">Tidak efektif</span>
                            </div>
                            <div class="nq-judul">{{ $j->mapelKelas->mapel->nama }} · {{ $j->kelas->nama }}</div>
                            <div class="nq-redup">{{ $s['libur'] }}</div>
                        </div>
                    @else
                        <a class="nq-kartu" href="{{ \App\Filament\Pages\AbsenKelas::getUrl(['jadwal' => $j->id]) }}" wire:navigate>
                            <div class="nq-kartu-atas">
                                <span class="nq-jam">{{ substr($j->jamPelajaran->mulai, 0, 5) }}–{{ substr($j->jamPelajaran->selesai, 0, 5) }}</span>
                                @if ($lengkap)
                                    <span class="nq-lencana nq-l-hijau nq-angka">{{ $s['tercatat'] }}/{{ $s['jumlah_santri'] }}</span>
                                @elseif ($s['tercatat'] > 0)
                                    <span class="nq-lencana nq-l-kuning nq-angka">{{ $s['tercatat'] }}/{{ $s['jumlah_santri'] }}</span>
                                @else
                                    <span class="nq-lencana nq-l-merah">Belum diabsen</span>
                                @endif
                            </div>
                            <div class="nq-judul">{{ $j->mapelKelas->mapel->nama }} · {{ $j->kelas->nama }}</div>
                            <div class="nq-redup" style="display:flex; gap:.4rem; flex-wrap:wrap; margin-top:.35rem">
                                <x-nq.rumpun :nilai="$j->mapelKelas->mapel->rumpun" />
                                <span>{{ $j->kelas->unit->kode }}</span>
                                <span class="nq-lencana {{ $s['jurnal'] ? 'nq-l-hijau' : 'nq-l-abu' }}">{{ $s['jurnal'] ? 'Jurnal terisi' : 'Jurnal belum' }}</span>
                                @if ($s['pengganti'])
                                    <span class="nq-lencana nq-l-biru">Pengganti</span>
                                @endif
                                @if ($s['digantikan'])
                                    <span class="nq-lencana nq-l-kuning">Digantikan {{ $s['digantikan']->pengganti?->nama() }}</span>
                                @endif
                            </div>
                        </a>
                        @if (\App\Filament\Pages\IsiJurnal::canAccess())
                            <a class="nq-tombol" href="{{ \App\Filament\Pages\IsiJurnal::getUrl(['jadwal' => $j->id]) }}" wire:navigate>{{ $s['jurnal'] ? 'Buka jurnal' : 'Isi jurnal & foto' }}</a>
                        @endif
                    @endif
                </div>
            @empty
                <x-nq.empty-state ikon="kalender">Tidak ada jadwal mengajar hari ini.</x-nq.empty-state>
            @endforelse
        @endif

        @if ($perwalian->isNotEmpty())
            <div class="nq-bagian">Absen harian kelas perwalian</div>
            <div class="nq-daftar">
                @foreach ($perwalian as $p)
                    @if ($p['libur'])
                        <div class="nq-kartu" style="opacity:.7">
                            <div class="nq-kartu-atas"><span class="nq-judul">Kelas {{ $p['kelas']->nama }}</span><span class="nq-lencana nq-l-abu">Tidak efektif</span></div>
                            <div class="nq-redup">{{ $p['libur'] }}</div>
                        </div>
                    @else
                        <a class="nq-kartu" href="{{ \App\Filament\Pages\AbsenKelas::getUrl(['kelas' => $p['kelas']->id]) }}" wire:navigate>
                            <div class="nq-kartu-atas">
                                <span class="nq-judul">Kelas {{ $p['kelas']->nama }} <span class="nq-redup">· {{ $p['kelas']->unit->kode }}</span></span>
                                @if ($p['santri'] > 0 && $p['tercatat'] >= $p['santri'])
                                    <span class="nq-lencana nq-l-hijau nq-angka">{{ $p['tercatat'] }}/{{ $p['santri'] }}</span>
                                @else
                                    <span class="nq-lencana nq-l-merah">Belum diabsen</span>
                                @endif
                            </div>
                            <div class="nq-redup">{{ $p['santri'] }} {{ mb_strtolower(istilah('santri')) }}</div>
                        </a>
                    @endif
                @endforeach
            </div>
        @endif

        @if ($pilihanKelas !== [])
            <div class="nq-bagian">Absen harian kelas lain</div>
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="kelasLain" aria-label="Pilih kelas">
                    <option value="">— pilih kelas —</option>
                    @foreach ($pilihanKelas as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        @endif
    </div>
</x-filament-panels::page>
