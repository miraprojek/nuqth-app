<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        @if ($pratinjau !== null)
            <section class="nq-akd-lembar nq-uj-pratinjau" aria-label="Pratinjau pembagian pengawas">
                <div class="nq-akd-bilah"><strong>Pratinjau pembagian pengawas</strong>
                    <span class="nq-ringkas-ket"><span class="nq-angka">{{ $pratinjau['ditugaskan'] }}</span> penugasan baru · selisih beban <span class="nq-angka">{{ $pratinjau['selisih_beban'] }}</span></span>
                </div>
                @if ($pratinjau['kurang'] !== [])
                    <p class="nq-uj-catatan"><x-nq.status jenis="danger">Kurang</x-nq.status> <span class="nq-angka">{{ count($pratinjau['kurang']) }}</span> kursi pengawas tidak terisi: calon kurang atau semua bentrok.</p>
                @else
                    <p class="nq-uj-catatan"><x-nq.status jenis="ok">Lengkap</x-nq.status> Semua ruang dan cadangan terisi untuk <span class="nq-angka">{{ $pratinjau['sesi'] }}</span> sesi.</p>
                @endif
                <div class="nq-uj-tombol">
                    <x-filament::button wire:click="terapkan" icon="heroicon-o-check">Terapkan</x-filament::button>
                    <x-filament::button wire:click="batalPratinjau" color="gray">Batal</x-filament::button>
                </div>
            </section>
        @endif

        <div class="nq-uj-jadwal-tata">
            <section class="nq-akd-lembar" aria-label="Pengawas per sesi" data-nq-tur="ujian-pengawas">
                <div class="nq-akd-bilah"><strong>Pengawas per sesi</strong><span class="nq-ringkas-ket"><span class="nq-angka">{{ $perlu }}</span> pengawas per ruang</span></div>
                @forelse ($sesi as $kunci => $daftar)
                    @php [$tgl, $ke] = explode('|', $kunci); $cad = $tugas['c|'.$kunci] ?? collect(); @endphp
                    <div class="nq-uj-sesi-blok">
                        <h3>{{ $tanggal($tgl) }} · Sesi {{ $ke }} <small class="nq-angka">{{ $daftar->first()->mulai->format('H.i') }}–{{ $daftar->max('selesai')->format('H.i') }}</small></h3>
                        <ul class="nq-uj-temuan">
                            @foreach ($daftar as $rs)
                                @php $t = $tugas['r|'.$rs->id] ?? collect(); $aktif = $t->where('status', 'bertugas'); @endphp
                                <li class="nq-uj-pengawas-baris">
                                    <span><strong>{{ $rs->ruang->nama }}</strong>
                                        @if ($aktif->count() < $perlu)<x-nq.status jenis="warn">Kurang {{ $perlu - $aktif->count() }}</x-nq.status>@endif
                                    </span>
                                    <span class="nq-uj-nama-daftar">
                                        @forelse ($t as $p)
                                            <span @class(['is-diganti' => $p->status === 'diganti'])>
                                                {{ $p->pegawai->nama() }}@if ($p->dikunci) <x-nq.status jenis="netral">Manual</x-nq.status>@endif
                                                @if ($p->status === 'diganti')<x-nq.status jenis="danger">Diganti</x-nq.status>@elseif ($p->hadir_pada)<x-nq.status jenis="ok">Hadir</x-nq.status>@endif
                                                @if ($terbuka && $p->status === 'bertugas')
                                                    <button type="button" class="nq-uj-taut" wire:click="mountAction('ganti', { id: {{ $p->id }} })">Ganti</button>
                                                @endif
                                            </span>
                                        @empty
                                            <small>Belum ada</small>
                                        @endforelse
                                    </span>
                                    @if ($terbuka)
                                        <button type="button" class="nq-uj-taut" wire:click="mountAction('isi', { rs: {{ $rs->id }}, tanggal: '{{ $tgl }}', sesi: {{ $ke }} })">Ubah</button>
                                    @endif
                                </li>
                            @endforeach
                            <li class="nq-uj-pengawas-baris">
                                <span><strong>Cadangan</strong></span>
                                <span class="nq-uj-nama-daftar">{{ $cad->where('status', 'bertugas')->map(fn ($p) => $p->pegawai->nama())->join(', ') ?: '—' }}</span>
                                @if ($terbuka)
                                    <button type="button" class="nq-uj-taut" wire:click="mountAction('isi', { tanggal: '{{ $tgl }}', sesi: {{ $ke }} })">Ubah</button>
                                @endif
                            </li>
                        </ul>
                    </div>
                @empty
                    <x-nq.empty-state ikon="orang" judul="Belum ada ruang-sesi">Susun jadwal tulis dan tempatkan peserta, lalu bagi pengawas.</x-nq.empty-state>
                @endforelse
            </section>

            <aside class="nq-akd-lembar" aria-label="Beban pengawas">
                <div class="nq-akd-bilah"><strong>Beban</strong>
                    <x-nq.status :jenis="$selisih <= 1 ? 'ok' : 'warn'">Selisih <span class="nq-angka">{{ $selisih }}</span></x-nq.status>
                </div>
                <table class="nq-uj-tabel">
                    <thead><tr><th scope="col">Pegawai</th><th scope="col" class="nq-angka">Ruang</th><th scope="col" class="nq-angka">Cadangan</th></tr></thead>
                    <tbody>
                        @foreach ($beban as $b)
                            <tr><td>{{ $b['nama'] }}</td><td class="nq-angka">{{ $b['ruang'] }}</td><td class="nq-angka">{{ $b['cadangan'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </aside>
        </div>
    </div>
</x-filament-panels::page>
