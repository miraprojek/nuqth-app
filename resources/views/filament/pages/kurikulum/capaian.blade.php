{{-- Dasbor Capaian Kurikulum (Tahap 12B, D-143): bento 4 angka + kartu per jalur, bidang studi/mapel, rombel, guru. --}}
<x-filament-panels::page>
    @php
        $t = $data['total'];
        $angka = fn (int $n): string => number_format($n, 0, ',', '.');
        $perMapel = $this->rinci === 'mapel';
        $guru = mb_strtolower(istilah('ustadz'));
    @endphp
    <div class="nq-op nq-capaian">
        <section class="nq-op-kartu nq-capaian-filter" aria-label="Periode dan jalur">
            <div class="nq-op-field">
                <label for="capaian-ta">Tahun ajaran</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="capaian-ta" wire:model.live="ta">
                        @foreach ($pilihanTahun as $nama)<option value="{{ $nama }}">{{ $nama }}</option>@endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div class="nq-segmen" role="group" aria-label="Semester">
                @foreach (\App\Enums\Semester::cases() as $s)
                    <button type="button" wire:click="pilihSemester({{ $s->value }})" aria-pressed="{{ $this->semester === $s->value ? 'true' : 'false' }}">Semester {{ $s->value }}</button>
                @endforeach
            </div>
            <div class="nq-segmen" role="group" aria-label="Jalur">
                @foreach ($pilihanJalur as $nilai => $label)
                    <button type="button" wire:click="pilihJalur('{{ $nilai }}')" aria-pressed="{{ $this->jalur === $nilai ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </section>

        @if ($data['mapel_kelas'] === 0)
            <x-nq.empty-state ikon="kosong" judul="Belum ada mapel yang diajarkan">
                {{ $sendiri ? 'Anda belum tercatat sebagai pengampu pada pilihan ini.' : 'Tidak ada rombel dengan pengampu pada pilihan ini.' }}
            </x-nq.empty-state>
        @else
            <div class="nq-capaian-angka">
                <x-nq.ringkas-angka label="Silabus tuntas" :nilai="$t['persen_butir'] === null ? '—' : $t['persen_butir'].'%'"
                    :ket="$t['butir'] === 0 ? 'Silabus belum diisi' : $angka($t['tuntas']).' dari '.$angka($t['butir']).' butir, '.$angka($t['sebagian']).' sebagian'">
                    <x-nq.progres :nilai="$t['persen_butir'] ?? 0" label="Silabus tuntas" />
                </x-nq.ringkas-angka>
                <x-nq.ringkas-angka label="Pertemuan terlaksana" :nilai="$t['persen_pertemuan'] === null ? '—' : $t['persen_pertemuan'].'%'"
                    :ket="$t['target'] === 0 ? 'Target belum dapat dihitung' : $angka($t['terlaksana']).' dari '.$angka($t['target']).' pertemuan'">
                    <x-nq.progres :nilai="$t['persen_pertemuan'] ?? 0" jenis="netral" label="Pertemuan terlaksana" />
                </x-nq.ringkas-angka>
                <x-nq.ringkas-angka label="Hishoh per pekan" :nilai="$angka($data['hishoh'])"
                    :ket="$angka($data['mapel_kelas']).' mapel-rombel, '.$data['pekan'].' pekan efektif'" />
                <x-nq.ringkas-angka label="RPP / I'dad disetujui" :nilai="$angka($data['rencana_disetujui']).'/'.$angka($data['mapel_kelas'])" ket="mapel-rombel punya rencana ajar">
                    <x-nq.progres :nilai="\App\Queries\Kurikulum\CapaianKurikulum::persen($data['rencana_disetujui'], $data['mapel_kelas']) ?? 0" label="Rencana ajar disetujui" />
                </x-nq.ringkas-angka>
            </div>

            <div class="nq-capaian-kisi">
                <section class="nq-op-kartu nq-op-kartu-flush" aria-labelledby="capaian-jalur">
                    <div class="nq-op-kartu-kepala"><h2 id="capaian-jalur">Per jalur</h2></div>
                    <ul class="nq-capaian-daftar">@foreach ($data['jalur'] as $b)<x-nq.capaian-baris :baris="$b" />@endforeach</ul>
                </section>
                <section class="nq-op-kartu nq-op-kartu-flush" aria-labelledby="capaian-bidang">
                    <div class="nq-op-kartu-kepala">
                        <h2 id="capaian-bidang">Per {{ $perMapel ? 'mapel' : 'bidang studi' }}</h2>
                        <div class="nq-segmen" role="group" aria-label="Rincian">
                            <button type="button" wire:click="pilihRinci('bidang')" aria-pressed="{{ $perMapel ? 'false' : 'true' }}">Bidang studi</button>
                            <button type="button" wire:click="pilihRinci('mapel')" aria-pressed="{{ $perMapel ? 'true' : 'false' }}">Mapel</button>
                        </div>
                    </div>
                    <ul class="nq-capaian-daftar" tabindex="0" aria-labelledby="capaian-bidang">@foreach ($data[$perMapel ? 'mapel' : 'bidang'] as $b)<x-nq.capaian-baris :baris="$b" />@endforeach</ul>
                </section>
                <section class="nq-op-kartu nq-op-kartu-flush" aria-labelledby="capaian-rombel">
                    <div class="nq-op-kartu-kepala"><h2 id="capaian-rombel">Per rombel</h2><span class="nq-op-redup nq-angka">{{ count($data['rombel']) }} rombel</span></div>
                    <ul class="nq-capaian-daftar" tabindex="0" aria-labelledby="capaian-rombel">@foreach ($data['rombel'] as $b)<x-nq.capaian-baris :baris="$b" />@endforeach</ul>
                </section>
                @unless ($sendiri)
                    <section class="nq-op-kartu nq-op-kartu-flush" aria-labelledby="capaian-guru">
                        <div class="nq-op-kartu-kepala"><h2 id="capaian-guru">Per {{ $guru }}</h2><span class="nq-op-redup nq-angka">{{ count($data['guru']) }} orang</span></div>
                        <ul class="nq-capaian-daftar" tabindex="0" aria-labelledby="capaian-guru">@foreach ($data['guru'] as $b)<x-nq.capaian-baris :baris="$b" />@endforeach</ul>
                    </section>
                @endunless
            </div>
        @endif
    </div>
</x-filament-panels::page>
