<x-filament-panels::page>
    <div class="nq-akd">
        <x-filament::section>
            <div class="nq-akd-filter">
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
                <label class="nq-akd-label">
                    <span>Tanggal remedial</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" wire:model="tanggal" />
                    </x-filament::input.wrapper>
                </label>
                <label style="display:flex; gap:.5rem; align-items:center; padding-bottom:.5rem">
                    <x-filament::input.checkbox wire:model.live="hanyaBelum" />
                    <span>Hanya yang belum tuntas / sudah remedial</span>
                </label>
            </div>
        </x-filament::section>

        @if ($lembar === null)
            <x-nq.empty-state ikon="kosong" judul="Pilih kelas dan mata pelajaran">Daftar ketuntasan dihitung dari nilai akhir berbobot terhadap KKM/KKTP.</x-nq.empty-state>
        @else
            <div class="nq-akd-lembar">
                <div class="nq-akd-bilah">
                    <div class="nq-akd-info">
                        <strong>{{ $lembar['kelas']->nama }} · {{ $lembar['mapel']->nama }}</strong>
                        <span>KKM/KKTP <span class="nq-angka">{{ $lembar['kkm'] }}</span></span>
                    </div>
                    <div style="display:flex; gap:.5rem; flex-wrap:wrap">
                        <x-nq.status jenis="ok">✓ Tuntas <span class="nq-angka">{{ $ringkas['tuntas'] }}</span></x-nq.status>
                        <x-nq.status jenis="danger">✗ Belum tuntas <span class="nq-angka">{{ $ringkas['belum'] }}</span></x-nq.status>
                        <x-nq.status jenis="toska">↻ Remedial <span class="nq-angka">{{ $ringkas['remedial'] }}</span></x-nq.status>
                    </div>
                </div>

                @if ($baris->isEmpty())
                    <x-nq.empty-state ikon="centang" judul="Semua tuntas">Tidak ada {{ mb_strtolower(istilah('santri')) }} yang perlu remedial pada mapel ini.</x-nq.empty-state>
                @else
                    <div class="nq-akd-gulir">
                        <table class="nq-akd-tabel-biasa">
                            <thead>
                                <tr>
                                    <th>{{ istilah('santri') }}</th>
                                    <th class="nq-akd-num">Nilai awal</th>
                                    <th class="nq-akd-num">Remedial</th>
                                    <th class="nq-akd-num">Nilai rapor</th>
                                    <th>Status</th>
                                    @if ($bolehCatat)<th>Catat remedial</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($baris as $b)
                                    <tr wire:key="rem-{{ $b['santri_id'] }}">
                                        <td>{{ $b['nama'] }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $b['nis'] }}</span></td>
                                        <td class="nq-akd-num nq-angka">{{ \App\Filament\Pages\InputNilai::angka($b['akhir']) ?: '—' }}</td>
                                        <td class="nq-akd-num nq-angka">{{ \App\Filament\Pages\InputNilai::angka($b['remedial']) ?: '—' }}</td>
                                        <td class="nq-akd-num nq-angka"><strong>{{ \App\Filament\Pages\InputNilai::angka($b['rapor']) ?: '—' }}</strong></td>
                                        <td>
                                            @if ($b['tuntas'] === true)
                                                <x-nq.status jenis="ok">✓ Tuntas</x-nq.status>
                                            @elseif ($b['tuntas'] === false)
                                                <x-nq.status jenis="danger">✗ Belum tuntas</x-nq.status>
                                            @else
                                                <x-nq.status jenis="netral">Belum dinilai</x-nq.status>
                                            @endif
                                        </td>
                                        @if ($bolehCatat)
                                            <td>
                                                @if ($b['tuntas'] === false)
                                                    <form wire:submit="catat({{ $b['santri_id'] }})" style="display:flex; gap:.5rem; align-items:center">
                                                        <input type="text" inputmode="decimal" class="nq-akd-input-kecil nq-angka" wire:model="isian.{{ $b['santri_id'] }}" placeholder="0–100" aria-label="Nilai remedial {{ $b['nama'] }}" required>
                                                        <x-filament::button type="submit" size="sm">Simpan</x-filament::button>
                                                    </form>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="nq-akd-bantuan">Nilai rapor setelah remedial = nilai tertinggi antara nilai awal dan nilai remedial yang dibatasi KKM ({{ $lembar['kkm'] }}). Remedial tidak bisa dicatat setelah rapor kelas difinalkan.</p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
