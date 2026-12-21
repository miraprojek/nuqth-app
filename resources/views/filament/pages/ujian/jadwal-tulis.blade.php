<x-filament-panels::page>
    @php
        $merah = collect($radar)->where('tingkat', 'merah');
        $kuning = collect($radar)->where('tingkat', 'kuning');
    @endphp
    <div class="nq-akd nq-uj">
        @if ($pratinjau !== null)
            <section class="nq-akd-lembar nq-uj-pratinjau" aria-label="Pratinjau susun otomatis" data-nq-tur="ujian-pratinjau">
                <div class="nq-akd-bilah">
                    <strong>Pratinjau susun otomatis</strong>
                    <span class="nq-ringkas-ket"><span class="nq-angka">{{ $pratinjau['ditempatkan'] }}</span> jadwal ditempatkan{{ $pratinjau['terkunci'] ? ', '.$pratinjau['terkunci'].' tetap' : '' }}</span>
                </div>
                @if ($pratinjau['gagal'] !== [])
                    <p class="nq-uj-catatan"><x-nq.status jenis="danger">Tidak muat</x-nq.status> {{ implode(', ', $pratinjau['gagal']) }}. Tambah hari atau sesi, atau longgarkan batas ujian per hari.</p>
                @endif
                <ul class="nq-uj-ruang">
                    @foreach (collect($pratinjau['rincian'])->sortBy(['tanggal', 'sesi']) as $r)
                        <li><span><strong>{{ $r['nama'] }}</strong> <small>tingkat {{ $r['tingkat'] }}{{ $r['bobot'] >= 3 ? ' · berat' : '' }}</small></span>
                            <span>{{ \Illuminate\Support\Carbon::parse($r['tanggal'])->translatedFormat('D d M') }} · sesi {{ $r['sesi'] }}</span></li>
                    @endforeach
                </ul>
                <div class="nq-uj-tombol">
                    <x-filament::button wire:click="terapkan" icon="heroicon-o-check">Terapkan</x-filament::button>
                    <x-filament::button wire:click="batalPratinjau" color="gray">Batal</x-filament::button>
                </div>
            </section>
        @endif

        <div class="nq-uj-jadwal-tata">
            <section class="nq-akd-lembar" aria-label="Kisi jadwal ujian tulis" data-nq-tur="ujian-kisi-jadwal">
                <div class="nq-akd-bilah">
                    <strong>Kisi jadwal</strong>
                    <span class="nq-ringkas-ket"><span class="nq-angka">{{ $jumlahButir - count($belum) }}/{{ $jumlahButir }}</span> mapel × tingkat terjadwal</span>
                </div>

                @if ($hari === [])
                    <x-nq.empty-state ikon="kalender" judul="Belum ada hari ujian">Periksa rentang tanggal event dan pengaturan hari Minggu.</x-nq.empty-state>
                @else
                    <div class="nq-uj-kisi-gulir">
                        <table class="nq-uj-kisi" x-data="{ seret: null }">
                            <thead>
                                <tr>
                                    <th scope="col">Hari</th>
                                    @foreach ($slot as $i => $s)
                                        <th scope="col">Sesi {{ $i + 1 }} <small class="nq-angka">{{ $s['mulai'] }}–{{ $s['selesai'] }}</small></th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($hari as $tanggal)
                                    @php $t = \Illuminate\Support\Carbon::parse($tanggal); @endphp
                                    <tr>
                                        <th scope="row">{{ $t->translatedFormat('l') }}<small>{{ $t->translatedFormat('d M') }}</small></th>
                                        @foreach ($slot as $i => $s)
                                            <td @if ($bisaSusun) x-on:dragover.prevent x-on:drop.prevent="seret && $wire.pindahkan(seret, '{{ $tanggal }}', {{ $i + 1 }}); seret = null" @endif>
                                                @foreach ($sel[$tanggal.'|'.($i + 1)] ?? [] as $j)
                                                    @php
                                                        $temuan = $radarJadwal[$j->id] ?? [];
                                                        $adaMerah = collect($temuan)->contains('tingkat', 'merah');
                                                        $berat = ($j->mapel->kesukaran?->bobot() ?? 2) >= 3;
                                                    @endphp
                                                    <article @class(['nq-uj-kartu-jadwal', 'is-merah' => $adaMerah, 'is-kuning' => ! $adaMerah && $temuan !== [], 'is-kunci' => $j->dikunci])
                                                        @if ($bisaSusun && ! $j->dikunci) draggable="true" x-on:dragstart="seret = {{ $j->id }}" x-on:dragend="seret = null" @endif
                                                        wire:key="jadwal-{{ $j->id }}">
                                                        <strong>{{ $j->mapel->nama }}</strong>
                                                        <small>Tingkat {{ $j->tingkat }} · {{ $j->kelas->map(fn ($k) => $k->kelasModel->nama)->join(', ') }}</small>
                                                        <span class="nq-uj-kartu-tanda">
                                                            @if ($berat)<x-nq.status jenis="warn">Berat</x-nq.status>@endif
                                                            @if ($j->dikunci)<x-nq.status jenis="netral">Terkunci</x-nq.status>@endif
                                                            @if ($adaMerah)<x-nq.status jenis="danger">Bentrok</x-nq.status>@elseif ($temuan !== [])<x-nq.status jenis="warn">Periksa</x-nq.status>@endif
                                                        </span>
                                                        @if ($bisaSusun)
                                                            <span class="nq-uj-kartu-aksi">
                                                                <button type="button" wire:click="mountAction('ubahJadwal', { id: {{ $j->id }} })">Pindahkan</button>
                                                                <button type="button" wire:click="kunci({{ $j->id }})">{{ $j->dikunci ? 'Lepas kunci' : 'Kunci' }}</button>
                                                            </span>
                                                        @endif
                                                    </article>
                                                @endforeach
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($belum !== [])
                    <div class="nq-uj-belum">
                        <strong>Belum terjadwal</strong>
                        <ul>
                            @foreach ($belum as $b)
                                <li>{{ $b['nama'] }} <small>tingkat {{ $b['tingkat'] }}{{ $b['bobot'] >= 3 ? ' · berat' : '' }}</small></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            <aside class="nq-akd-lembar nq-uj-radar" aria-label="Conflict Radar" data-nq-tur="ujian-radar">
                <div class="nq-akd-bilah">
                    <strong>Radar bentrok</strong>
                    <span class="nq-uj-lencana">
                        <x-nq.status :jenis="$merah->isEmpty() ? 'ok' : 'danger'">Merah <span class="nq-angka">{{ $merah->count() }}</span></x-nq.status>
                        <x-nq.status :jenis="$kuning->isEmpty() ? 'ok' : 'warn'">Kuning <span class="nq-angka">{{ $kuning->count() }}</span></x-nq.status>
                    </span>
                </div>
                @if ($radar === [])
                    <p class="nq-uj-catatan"><x-nq.status jenis="ok">Bersih</x-nq.status> Tidak ada bentrok yang terdeteksi.</p>
                @else
                    <ul class="nq-uj-temuan">
                        @foreach ($radar as $t)
                            <li @class(['is-merah' => $t['tingkat'] === 'merah'])>
                                <x-nq.status :jenis="$t['tingkat'] === 'merah' ? 'danger' : 'warn'">{{ \App\Queries\Ujian\RadarUjian::LABEL[$t['kode']] ?? $t['kode'] }}</x-nq.status>
                                <span>{{ $t['pesan'] }}</span>
                                @if ($t['jadwal_id'] && $bisaSusun)
                                    <button type="button" class="nq-uj-taut" wire:click="mountAction('ubahJadwal', { id: {{ $t['jadwal_id'] }} })">Pindahkan jadwal</button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </aside>
        </div>
    </div>
</x-filament-panels::page>
