@php
    use App\Support\Format\AngkaId;
    $f = fn (?float $v): string => AngkaId::nilai($v);
    $formal = $jalur === 'formal';
    $labelUjian = $formal ? 'Nilai Ujian Sekolah' : "Nilai Ujian Niha'i";
    $nihai = isset($isi['bobot_rapor_nihai']);
@endphp
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section>
            <div class="nq-akd-filter">
                <label class="nq-akd-label"><span>Jalur</span>
                    <x-filament::input.wrapper><x-filament::input.select wire:model.live="jalur" data-nq-tur="transkrip-jalur">
                        <option value="pondok_tmi">Pondok TMI</option><option value="formal">Formal (SMP/SMA/SMK)</option>
                    </x-filament::input.select></x-filament::input.wrapper>
                </label>
                <label class="nq-akd-label"><span>Rombel</span>
                    <x-filament::input.wrapper><x-filament::input.select wire:model.live="kelasId">
                        @foreach ($pilihanKelas as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                    </x-filament::input.select></x-filament::input.wrapper>
                </label>
                @if ($tab === 'transkrip')
                    <label class="nq-akd-label"><span>{{ istilah('santri') }}</span>
                        <x-filament::input.wrapper><x-filament::input.select wire:model.live="santriId">
                            <option value="">— pilih —</option>
                            @foreach ($anggota as $s)<option value="{{ $s->id }}">{{ $s->nama }}</option>@endforeach
                        </x-filament::input.select></x-filament::input.wrapper>
                    </label>
                @elseif ($tab === 'us')
                    <label class="nq-akd-label"><span>Mata pelajaran</span>
                        <x-filament::input.wrapper><x-filament::input.select wire:model.live="mapelId">
                            <option value="">— pilih —</option>
                            @foreach ($mapel as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select></x-filament::input.wrapper>
                    </label>
                @endif
            </div>
        </x-filament::section>

        @if ($formal || $kelasAkhir)
            <x-filament::tabs label="Bagian transkrip">
                <x-filament::tabs.item :active="$tab === 'transkrip'" wire:click="pilihTab('transkrip')" icon="heroicon-m-document-text">Transkrip</x-filament::tabs.item>
                <x-filament::tabs.item :active="$tab === 'us'" wire:click="pilihTab('us')" icon="heroicon-m-pencil-square">{{ $labelUjian }}</x-filament::tabs.item>
                @unless ($formal)<x-filament::tabs.item :active="$tab === 'praktik'" wire:click="pilihTab('praktik')" icon="heroicon-m-clipboard-document-check">Nilai Ujian Praktik</x-filament::tabs.item>@endunless
            </x-filament::tabs>
        @endif

        @if ($kelas === null)
            <x-nq.empty-state ikon="kosong" judul="Belum ada rombel">Rombel jalur ini belum punya anggota di unit Anda.</x-nq.empty-state>
        @elseif ($tab === 'us')
            @if ($mapelId === null)
                <x-nq.empty-state ikon="kosong" judul="Pilih mata pelajaran">Isian {{ $labelUjian }} tampil per mata pelajaran. Kosongkan bila mapel tidak diujikan.</x-nq.empty-state>
            @else
                <form wire:submit="simpanUs" class="nq-akd-lembar">
                    <div class="nq-akd-gulir">
                        <table class="nq-akd-tabel-biasa">
                            <thead><tr><th>{{ istilah('santri') }}</th><th class="nq-akd-num">{{ $labelUjian }} (0–100)</th></tr></thead>
                            <tbody>
                            @foreach ($anggota as $s)
                                <tr wire:key="us-{{ $s->id }}">
                                    <td>{{ $s->nama }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $s->nis }}</span></td>
                                    <td class="nq-akd-num"><input class="nq-akd-input-kecil nq-angka" type="text" inputmode="decimal" maxlength="6" placeholder="tidak diujikan" style="width:9rem; text-align:right"
                                        aria-label="{{ $labelUjian }} {{ $s->nama }}" wire:model="us.{{ $s->id }}" @disabled(! $bolehUs)></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($bolehUs)<div class="nq-akd-bilah"><span class="nq-akd-info">Kosong = "tidak diujikan"; nilai akhir memakai rata-rata rapor.</span><x-filament::button type="submit" icon="heroicon-m-check">Simpan nilai</x-filament::button></div>@endif
                </form>
            @endif
        @elseif ($tab === 'praktik')
            @if ($komponen->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada komponen praktik">Tambahkan komponen ujian praktik unit ini di Pengaturan Ijazah.</x-nq.empty-state>
            @else
                <form wire:submit="simpanPraktik" class="nq-akd-lembar">
                    <div class="nq-akd-gulir">
                        <table class="nq-akd-tabel-biasa">
                            <thead><tr><th>{{ istilah('santri') }}</th>@foreach ($komponen as $k)<th>{{ $k->nama_id }}<br><span class="nq-angka">KKM {{ $k->kkm }}</span>@if ($k->wajib_lulus) · wajib @endif</th>@endforeach</tr></thead>
                            <tbody>
                            @foreach ($anggota as $s)
                                <tr wire:key="pr-{{ $s->id }}">
                                    <td>{{ $s->nama }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $s->nis }}</span></td>
                                    @foreach ($komponen as $k)
                                        <td>
                                            <input class="nq-akd-input-kecil nq-angka" type="text" inputmode="decimal" maxlength="6" placeholder="0–100" style="width:9rem; text-align:right"
                                                aria-label="Nilai {{ $k->nama_id }} {{ $s->nama }}" wire:model="praktik.{{ $s->id }}.{{ $k->id }}.nilai" @disabled(! $bolehUs)>
                                            <input class="nq-akd-input-kecil" type="text" maxlength="255" placeholder="catatan" style="width:9rem; margin-top:.25rem"
                                                aria-label="Catatan {{ $k->nama_id }} {{ $s->nama }}" wire:model="praktik.{{ $s->id }}.{{ $k->id }}.catatan" @disabled(! $bolehUs)>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($bolehUs)<div class="nq-akd-bilah"><span class="nq-akd-info">Kosong = belum diuji dan tidak ikut rata-rata.</span><x-filament::button type="submit" icon="heroicon-m-check">Simpan nilai</x-filament::button></div>@endif
                </form>
            @endif
        @elseif ($santri === null)
            <div class="nq-akd-lembar">
                <div class="nq-akd-gulir">
                    <table class="nq-akd-tabel-biasa">
                        <thead><tr><th>{{ istilah('santri') }}</th><th>Transkrip</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($anggota as $s)
                            @php $t = $terbit->get($s->id); @endphp
                            <tr wire:key="tr-{{ $s->id }}">
                                <td>{{ $s->nama }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $s->nis }}</span></td>
                                <td>@if ($t)<x-nq.status jenis="ok">Terbit</x-nq.status> <span class="nq-kode">{{ $t->nomor }}</span>@else<x-nq.status jenis="netral">Belum terbit</x-nq.status>@endif</td>
                                <td style="text-align:right"><x-filament::button size="sm" color="gray" wire:click="$set('santriId', {{ $s->id }})">Buka</x-filament::button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif ($isi === null)
            <x-nq.empty-state ikon="kosong" judul="Belum ada rapor final">Transkrip disusun dari rapor yang sudah final atau terbit pada jalur ini.</x-nq.empty-state>
        @else
            @php $t = $terbit->get($santri->id); $maks = $isi['semester_maks']; @endphp
            <section class="nq-kpi">
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Semester terisi</span><strong class="nq-kpi-angka nq-angka">{{ $isi['semester_terisi'] }}/{{ $maks }}</strong></div>
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">{{ $formal ? 'Rata-rata nilai akhir' : 'Rata-rata kumulatif' }}</span><strong class="nq-kpi-angka nq-angka">{{ $f($isi['rata']) }}</strong></div>
                @unless ($formal)
                    <div class="nq-kpi-kartu"><span class="nq-kpi-label">IPK (4,00)</span><strong class="nq-kpi-angka nq-angka">{{ $f($isi['ipk']) }}</strong><span class="nq-kpi-label">{{ $isi['predikat']['id'] ?? '–' }}</span></div>
                @endunless
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">Nomor transkrip</span><strong class="nq-kode">{{ $t?->nomor ?? 'Belum terbit' }}</strong>@if ($t?->verifikasi)<span class="nq-kode nq-kpi-label">{{ $t->verifikasi->kode }}</span>@endif</div>
            </section>
            <div class="nq-akd-lembar">
                <div class="nq-akd-bilah">
                    <div class="nq-akd-info"><strong>{{ $santri->nama }}</strong><span>{{ $isi['kelas'] }} · {{ $isi['tahun_ajaran'] }}</span></div>
                    <div style="display:flex; gap:.5rem; flex-wrap:wrap">
                        <x-filament::button color="gray" icon="heroicon-m-arrow-left" wire:click="$set('santriId', null)">Daftar</x-filament::button>
                        @if ($t)<x-filament::button tag="a" color="gray" icon="heroicon-m-printer" target="_blank" :href="route('filament.admin.akademik.transkrip', ['transkrip' => $t->id])">Cetak PDF</x-filament::button>@endif
                        {{ $this->terbitkanAction }}
                    </div>
                </div>
                <div class="nq-akd-gulir">
                    <table class="nq-akd-tabel-biasa">
                        <thead><tr><th>Mata pelajaran</th>@for ($i = 1; $i <= $maks; $i++)<th class="nq-akd-num">{{ $i }}</th>@endfor<th class="nq-akd-num">Rata-rata</th>@if ($formal)<th class="nq-akd-num">US</th><th class="nq-akd-num">Akhir</th>@else @if ($nihai)<th class="nq-akd-num">Niha'i</th><th class="nq-akd-num">Akhir</th>@endif<th>Predikat</th>@endif</tr></thead>
                        <tbody>
                        @foreach ($isi['grup'] as $g)
                            <tr><td colspan="{{ $maks + 5 }}"><strong>{{ $formal ? $g['label'] : trim($g['kode'].'. '.$g['id'], '. ') }}</strong></td></tr>
                            @foreach ($g['mapel'] as $m)
                                <tr>
                                    <td>{{ $m['nama'] }}</td>
                                    @for ($i = 1; $i <= $maks; $i++)<td class="nq-akd-num nq-angka">{{ isset($m['nilai'][$i]) ? ($formal ? $m['nilai'][$i] : $f($m['nilai'][$i])) : '–' }}</td>@endfor
                                    <td class="nq-akd-num nq-angka"><strong>{{ $f($m['rata']) }}</strong></td>
                                    @if ($formal)<td class="nq-akd-num nq-angka">{{ $m['us'] === null ? 'tidak diujikan' : $f($m['us']) }}</td><td class="nq-akd-num nq-angka"><strong>{{ $f($m['akhir']) }}</strong></td>@else @if ($nihai)<td class="nq-akd-num nq-angka">{{ $f($m['nihai']) }}</td><td class="nq-akd-num nq-angka"><strong>{{ $f($m['akhir']) }}</strong></td>@endif<td>{{ $m['huruf'] ?? '–' }}</td>@endif
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if (isset($isi['praktik']))
                    <div class="nq-akd-gulir">
                        <table class="nq-akd-tabel-biasa">
                            <thead><tr><th>Ujian praktik</th><th class="nq-akd-num">KKM</th><th class="nq-akd-num">Nilai</th><th>Predikat</th></tr></thead>
                            <tbody>
                            @foreach ($isi['praktik'] as $p)
                                <tr><td>{{ $p['nama_id'] }}@unless ($p['masuk_kumulatif']) <span style="color:var(--nuqth-ink-muted)">(di luar rata-rata)</span>@endunless</td><td class="nq-akd-num nq-angka">{{ $p['kkm'] }}</td><td class="nq-akd-num nq-angka"><strong>{{ $f($p['nilai']) }}</strong></td><td>{{ $p['predikat']['huruf'] ?? '–' }} {{ $p['predikat']['id'] ?? '' }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="nq-akd-bantuan">Angka di atas dibaca dari rapor final terbaru. PDF memakai isi yang dibekukan saat transkrip terakhir diterbitkan.</p>
            </div>
        @endif
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
