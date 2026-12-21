{{-- Jadwal per kelas — UI v2 Sesi B (§15A.5): filter kapsul, kisi bento hari × jam, kolom Jam lengket saat digulir di HP. --}}
<x-filament-panels::page>
    <div class="nq-op">
        <section class="nq-op-kartu" aria-label="Pilih kelas">
            <div class="nq-op-filter">
                <div class="nq-op-field">
                    <label for="pilih-tipe">Jalur rombel</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="pilih-tipe" wire:model.live="tipe">
                            <option value="">Semua jalur</option>
                            @foreach (\App\Enums\TipeRombel::cases() as $t)
                                <option value="{{ $t->value }}">{{ $t->getLabel() }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="nq-op-field nq-op-field-lebar">
                    <label for="pilih-kelas">Kelas</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="pilih-kelas" wire:model.live="kelas">
                            @foreach ($pilihan as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                @if ($kelasTerpilih)
                    <div class="nq-op-field">
                        <label for="pilih-santri">{{ istilah('santri') }} (opsional)</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="pilih-santri" wire:model.live="santri">
                                <option value="">Semua peserta rombel</option>
                                @foreach ($pilihanSantri as $id => $nama)
                                    <option value="{{ $id }}">{{ $nama }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                    <div class="nq-op-meta">
                        <x-nq.rumpun :nilai="$kelasTerpilih->tipe_rombel" />
                        <span>Wali kelas <strong>{{ $kelasTerpilih->waliKelas?->nama() ?? '—' }}</strong></span>
                        <span>Ruang <strong class="nq-kode">{{ $kelasTerpilih->ruang?->kode ?? '—' }}</strong></span>
                        <span>Profil jam <strong>{{ $kelasTerpilih->profil_jam->getLabel() }}</strong></span>
                    </div>
                @endif
            </div>
            @if ($kelasTerpilih)
                <div class="nq-segmen" role="group" aria-label="Tampilan jadwal" style="margin-top:1rem">
                    @foreach (['kisi' => 'Kisi kelas', ...\App\Queries\Akademik\JadwalGabungan::FILTER] as $kunci => $label)
                        <button type="button" wire:click="pilihTampilan('{{ $kunci }}')" aria-pressed="{{ $this->tampilan === $kunci ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif
        </section>

        @if (! $kelasTerpilih)
            <x-nq.empty-state ikon="kosong" judul="Belum ada kelas">Belum ada kelas di tahun ajaran aktif.</x-nq.empty-state>
        @elseif ($linimasa !== null)
            @if ($linimasa === [])
                <x-nq.empty-state ikon="kalender" judul="Belum ada jadwal">Belum ada slot untuk jalur ini.</x-nq.empty-state>
            @else
                <x-nq.linimasa-jadwal :jadwal="$linimasa" :semua-terbuka="true" />
            @endif
        @elseif ($jam->isEmpty())
            <x-nq.empty-state ikon="kosong" judul="Jam pelajaran belum diatur">Jam pelajaran untuk unit & profil ini belum diatur.</x-nq.empty-state>
        @else
            <section class="nq-op-kartu nq-op-kartu-flush" aria-label="Kisi jadwal {{ $kelasTerpilih->nama }}">
                <div class="nq-op-gulir">
                    <table class="nq-op-tabel nq-jadwal">
                        <thead>
                            <tr>
                                <th scope="col">Jam</th>
                                @foreach ($hari as $h)
                                    <th scope="col">{{ $h->getLabel() }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($jam as $j)
                                <tr @class(['nq-jadwal-istirahat' => $j->is_istirahat])>
                                    <td class="nq-jadwal-jam nq-angka">{{ $j->label() }}</td>
                                    @if ($j->is_istirahat)
                                        <td colspan="{{ count($hari) }}">Istirahat</td>
                                    @else
                                        @foreach ($hari as $h)
                                            @php($slot = $isi[$h->value][$j->id] ?? null)
                                            <td>
                                                @if ($slot)
                                                    @if ($bolehUbah)
                                                        <a class="nq-jadwal-slot" href="{{ \App\Filament\Resources\Jadwal\JadwalResource::getUrl('edit', ['record' => $slot]) }}">
                                                    @else
                                                        <div class="nq-jadwal-slot">
                                                    @endif
                                                            <span class="nq-jadwal-mapel">{{ $slot->mapelKelas->mapel->nama }}</span>
                                                            <span class="nq-jadwal-guru">{{ $slot->mapelKelas->pengampu?->nama() ?? '—' }}</span>
                                                            @if ($slot->ruang)
                                                                <span class="nq-jadwal-ruang nq-kode">{{ $slot->ruang->kode }}</span>
                                                            @endif
                                                    @if ($bolehUbah)
                                                        </a>
                                                    @else
                                                        </div>
                                                    @endif
                                                @else
                                                    <span class="nq-op-kosong" aria-label="Kosong">—</span>
                                                @endif
                                            </td>
                                        @endforeach
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
