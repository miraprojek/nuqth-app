<x-filament-panels::page>
    <div class="nq-akd">
        <x-filament::section>
            <div class="nq-akd-filter">
                <label class="nq-akd-label">
                    <span>Jalur rombel</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="jalur">
                            <option value="">Semua jalur</option>
                            @foreach (\App\Enums\TipeRombel::cases() as $t)
                                <option value="{{ $t->value }}">{{ $t->getLabel() }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-akd-label">
                    <span>Kelas &amp; mata pelajaran</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="mapelKelasId">
                            <option value="">— pilih —</option>
                            @foreach ($pilihan as $kelas => $mapel)
                                <optgroup label="{{ $kelas }}">
                                    @foreach ($mapel as $id => $nama)
                                        <option value="{{ $id }}">{{ $kelas }} · {{ $nama }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-akd-label">
                    <span>Semester</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="semester">
                            @foreach ($semesterPilihan as $v => $l)
                                <option value="{{ $v }}">{{ $l }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>
            @if ($konteks)
                <x-nq.konteks-rombel :konteks="$konteks" style="margin-top:1rem" />
            @endif
        </x-filament::section>

        @if ($lembar === null)
            <x-nq.empty-state ikon="kosong" judul="Pilih kelas dan mata pelajaran">{{ $pilihan === [] ? 'Anda belum menjadi pengampu mata pelajaran di tahun ajaran aktif.' : 'Lembar nilai tampil seperti spreadsheet: Tab ke kanan, Enter ke bawah, simpan otomatis.' }}</x-nq.empty-state>
        @elseif ($lembar['komponen'] === [])
            <x-nq.empty-state ikon="peringatan" judul="Komponen nilai belum diatur">Minta admin/kurikulum mengatur komponen & bobot nilai unit ini terlebih dahulu.</x-nq.empty-state>
        @else
            @php
                $kolom = count($lembar['komponen']);
                $totalBobot = array_sum(array_column($lembar['komponen'], 'bobot'));
            @endphp

            <div wire:key="lembar-{{ $lembar['mapel_kelas']->id }}-{{ $lembar['semester']->value }}-{{ $lembar['final'] ? 'f' : 'd' }}"
                x-data="nqGridNilai({ boleh: @js($bolehTulis) })"
                x-on:keydown.ctrl.s.prevent.window="simpanSekarang()"
                x-on:keydown.meta.s.prevent.window="simpanSekarang()"
                class="nq-akd-lembar">

                <div class="nq-akd-bilah">
                    <div class="nq-akd-info">
                        <strong>{{ $lembar['kelas']->nama }} · {{ $lembar['mapel']->nama }}</strong>
                        <span>KKM/KKTP <span class="nq-angka">{{ $lembar['kkm'] }}</span></span>
                        <span>Bobot total <span class="nq-angka">{{ $totalBobot }}%</span></span>
                        <span><span class="nq-angka">{{ count($lembar['baris']) }}</span> {{ mb_strtolower(istilah('santri')) }}</span>
                    </div>

                    @if ($lembar['final'])
                        <x-nq.status jenis="toska"><svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M10 2a4 4 0 0 0-4 4v2H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1h-1V6a4 4 0 0 0-4-4Zm-2.5 6V6a2.5 2.5 0 0 1 5 0v2h-5Z"/></svg> Final — nilai terkunci</x-nq.status>
                    @elseif ($bolehTulis)
                        <div class="nq-akd-simpan" role="status" aria-live="polite" :data-status="status">
                            <span class="nq-akd-simpan-ikon" aria-hidden="true">
                                <svg x-show="status === 'tersimpan'" viewBox="0 0 20 20"><path fill="currentColor" d="M8.2 13.6 4.6 10l-1.2 1.2 4.8 4.8 9-9-1.2-1.2z"/></svg>
                                <span x-show="status === 'menyimpan'" class="nq-akd-titik"></span>
                                <svg x-show="status === 'gagal' || status === 'kotor'" viewBox="0 0 20 20"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.75 4.5h1.5v5h-1.5v-5Zm0 6.5h1.5v1.5h-1.5V13Z"/></svg>
                            </span>
                            <span x-text="teks">Semua tersimpan</span>
                            <x-filament::button size="sm" color="gray" x-on:click="simpanSekarang()" x-bind:disabled="jumlahKotor === 0">
                                Simpan semua
                            </x-filament::button>
                        </div>
                    @else
                        <x-nq.status jenis="netral">Hanya lihat</x-nq.status>
                    @endif
                </div>

                <div class="nq-akd-gulir" role="region" aria-label="Lembar nilai" tabindex="-1">
                    <table class="nq-akd-tabel" role="grid">
                        <thead>
                            <tr>
                                <th scope="col" class="nq-akd-no">No</th>
                                <th scope="col" class="nq-akd-nama">{{ istilah('santri') }}</th>
                                @foreach ($lembar['komponen'] as $k)
                                    <th scope="col" class="nq-akd-num" title="{{ $k['nama'] }}">
                                        <span class="nq-akd-kolom">{{ $k['nama'] }}</span>
                                        <span class="nq-akd-bobot nq-angka">{{ $k['bobot'] }}%</span>
                                    </th>
                                @endforeach
                                <th scope="col" class="nq-akd-num">Akhir</th>
                                <th scope="col" class="nq-akd-num">Rapor</th>
                                <th scope="col">Ketuntasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lembar['baris'] as $r => $b)
                                @php $status = \App\Filament\Pages\InputNilai::status($b); @endphp
                                <tr wire:key="b-{{ $b['santri_id'] }}">
                                    <td class="nq-akd-no nq-angka">{{ $r + 1 }}</td>
                                    <th scope="row" class="nq-akd-nama">
                                        <span class="nq-akd-santri">{{ $b['nama'] }}</span>
                                        <span class="nq-kode">{{ $b['nis'] }}</span>
                                    </th>
                                    @foreach ($lembar['komponen'] as $c => $k)
                                        @php $v = $b['nilai'][$k['id']]; @endphp
                                        <td class="nq-akd-sel">
                                            <input type="text" inputmode="decimal" autocomplete="off" spellcheck="false"
                                                class="nq-akd-input nq-angka"
                                                value="{{ $v === null ? '' : rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',') }}"
                                                data-r="{{ $r }}" data-c="{{ $c }}"
                                                data-santri="{{ $b['santri_id'] }}" data-komponen="{{ $k['id'] }}"
                                                aria-label="{{ $k['nama'] }} — {{ $b['nama'] }}"
                                                @if (! $bolehTulis) readonly tabindex="-1" @endif
                                                x-on:focus="fokus($event)"
                                                x-on:input="ubah($event)"
                                                x-on:keydown="tombol($event)"
                                                x-on:blur="lepas($event)">
                                        </td>
                                    @endforeach
                                    <td class="nq-akd-num nq-angka" data-akhir="{{ $b['santri_id'] }}">{{ \App\Filament\Pages\InputNilai::angka($b['akhir']) }}</td>
                                    <td class="nq-akd-num nq-angka nq-akd-rapor" data-rapor="{{ $b['santri_id'] }}">
                                        {{ \App\Filament\Pages\InputNilai::angka($b['rapor']) }}
                                        @if ($b['remedial'] !== null)<span class="nq-akd-rem" title="Termasuk nilai remedial">R</span>@endif
                                    </td>
                                    <td class="nq-akd-status" data-status-santri="{{ $b['santri_id'] }}" data-status="{{ $status }}">
                                        <span class="nq-akd-st nq-akd-st-tuntas"><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M8.2 13.6 4.6 10l-1.2 1.2 4.8 4.8 9-9-1.2-1.2z"/></svg>Tuntas</span>
                                        <span class="nq-akd-st nq-akd-st-belum"><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M5.7 4.3 4.3 5.7 8.6 10l-4.3 4.3 1.4 1.4L10 11.4l4.3 4.3 1.4-1.4L11.4 10l4.3-4.3-1.4-1.4L10 8.6z"/></svg>Belum tuntas</span>
                                        <span class="nq-akd-st nq-akd-st-sebagian"><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm0 2v12a6 6 0 0 0 0-12Z"/></svg>Belum lengkap</span>
                                        <span class="nq-akd-st nq-akd-st-kosong">—</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="nq-akd-bantuan">
                    <kbd>Tab</kbd> sel berikutnya · <kbd>Enter</kbd> ke bawah · <kbd>↑</kbd><kbd>↓</kbd> pindah baris ·
                    <kbd>Esc</kbd> batalkan ketikan · <kbd>Ctrl</kbd>+<kbd>S</kbd> simpan semua. Nilai 0–100, desimal pakai koma.
                    Nilai akhir = rata-rata berbobot; rapor memakai nilai remedial bila lebih tinggi.
                </p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
