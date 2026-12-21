{{-- Silabus per tingkat & semester (Tahap 12B, D-140). Materi Arab selalu RTL + Amiri (x-nq.materi). --}}
<x-filament-panels::page>
    <div class="nq-op">
        <section class="nq-op-kartu" aria-label="Pilih tingkat dan mapel">
            <div class="nq-op-filter">
                <div class="nq-op-field">
                    <label for="silabus-jalur">Jalur</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="silabus-jalur" wire:model.live="jalur">
                            @foreach ($pilihanJalur as $j)
                                <option value="{{ $j->value }}">{{ $j->getLabel() }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="nq-op-field">
                    <label for="silabus-tingkat">Tingkat</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="silabus-tingkat" wire:model.live="tingkat">
                            @foreach ($pilihanTingkat as $t => $label)
                                <option value="{{ $t }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="nq-op-field nq-op-field-lebar">
                    <label for="silabus-mapel">Mata pelajaran</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="silabus-mapel" wire:model.live="mapel">
                            <option value="">Semua mapel (ringkasan)</option>
                            @foreach (collect($daftar)->groupBy('bidang') as $bidang => $baris)
                                <optgroup label="{{ $bidang }}">
                                    @foreach ($baris as $d)
                                        <option value="{{ $d['mapel']->id }}">{{ $d['mapel']->nama }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="nq-op-field">
                    <label for="silabus-ta">Tahun ajaran</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="silabus-ta" wire:model.live="ta">
                            @foreach ($pilihanTahun as $nama)
                                <option value="{{ $nama }}">{{ $nama }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>
            <div class="nq-segmen" role="group" aria-label="Semester" style="margin-top:1rem">
                @foreach (\App\Enums\Semester::cases() as $s)
                    <button type="button" wire:click="pilihSemester({{ $s->value }})" aria-pressed="{{ $this->semester === $s->value ? 'true' : 'false' }}">Semester {{ $s->value }} · {{ $s->getLabel() }}</button>
                @endforeach
            </div>
        </section>

        @if ($terpilih)
            @php($m = $terpilih['mapel'])
            @php($s = $terpilih['peta']['silabus'] ?? $terpilih['peta']['sumber'][0]['silabus'])
            <section class="nq-op-kartu nq-silabus" aria-label="Silabus {{ $m->nama }}" wire:key="silabus-{{ $m->id }}-{{ $this->tingkat }}-{{ $this->semester }}">
                <header class="nq-silabus-kepala">
                    <div>
                        <h2 class="nq-op-judul">{{ $m->nama }} — {{ $labelTingkat }}</h2>
                        @if ($m->nama_arab)<x-nq.arab tag="p" class="nq-silabus-arab">{{ $m->nama_arab }}</x-nq.arab>@endif
                    </div>
                    <div class="nq-op-meta">
                        <x-nq.rumpun :nilai="$m->rumpun" />
                        <span>SKS <strong class="nq-angka">{{ $s->bobot_sks ?? $m->bobot_sks ?? 'Belum diisi' }}</strong></span>
                        <span>Hishoh/pekan <strong class="nq-angka">{{ $s->hishoh_per_pekan ?? 'Mengikuti jadwal' }}</strong></span>
                    </div>
                </header>

                @foreach ($terpilih['peta']['sumber'] as $sumber)
                    @if ($sumber['silabus']->id !== $terpilih['peta']['silabus']?->id)
                        <p class="nq-silabus-sumber" data-nq-sumber>
                            <x-nq.status jenis="info">Memakai materi {{ $sumber['label'] }}</x-nq.status>
                            @if ($sumber['catatan'])<span class="nq-op-redup">{{ $sumber['catatan'] }}</span>@endif
                        </p>
                    @endif
                @endforeach

                <dl class="nq-silabus-info">
                    @if ($s->tujuan_pembelajaran)<div><dt>Tujuan pembelajaran</dt><dd><x-nq.materi :teks="$s->tujuan_pembelajaran" /></dd></div>@endif
                    @if ($s->kitab_pegangan)<div><dt>Kitab pegangan</dt><dd><x-nq.materi :teks="$s->kitab_pegangan" /></dd></div>@endif
                </dl>

                @foreach ($terpilih['peta']['butir']->groupBy(fn ($b) => $b->cabang_ilmu ?? '') as $cabang => $butir)
                    @if ($cabang !== '')<h3 class="nq-silabus-cabang">{{ $cabang }}</h3>@endif
                    <ol class="nq-silabus-butir">
                        @foreach ($butir as $b)
                            <li><x-nq.materi :teks="$b->materi" /></li>
                        @endforeach
                    </ol>
                @endforeach
                @if ($terpilih['peta']['butir']->isEmpty())
                    <x-nq.empty-state ikon="kosong" judul="Tidak ada materi di semester ini">Mapel ini tuntas di semester lain.</x-nq.empty-state>
                @endif
            </section>
        @elseif ($daftar === [])
            <x-nq.empty-state ikon="kosong" judul="Silabus belum diisi">Belum ada silabus untuk {{ $labelTingkat }} tahun ajaran {{ $this->ta }}.</x-nq.empty-state>
        @else
            <section class="nq-op-kartu nq-op-kartu-flush" aria-label="Ringkasan mapel {{ $labelTingkat }}">
                <div class="nq-op-kartu-kepala"><h2>{{ $labelTingkat }} · {{ count($daftar) }} mapel</h2><x-nq.rumpun :nilai="$tipe" /></div>
                <div class="nq-op-gulir">
                    <table class="nq-op-tabel">
                        <thead><tr><th scope="col">Mata pelajaran</th><th scope="col">Bidang studi</th><th scope="col">Sumber materi</th><th scope="col" class="nq-op-num">Butir</th></tr></thead>
                        <tbody>
                            @foreach ($daftar as $d)
                                <tr wire:key="mapel-{{ $d['mapel']->id }}">
                                    <td><button type="button" class="nq-silabus-pilih" wire:click="$set('mapel', {{ $d['mapel']->id }})">{{ $d['mapel']->nama }}</button></td>
                                    <td>{{ $d['bidang'] }}</td>
                                    <td>{{ implode(' + ', array_column($d['peta']['sumber'], 'label')) }}</td>
                                    <td class="nq-op-num">{{ $d['peta']['butir']->count() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
