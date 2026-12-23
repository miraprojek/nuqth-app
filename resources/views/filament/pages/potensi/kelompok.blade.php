@php
    $ket = fn (int $id): string => isset($siswa[$id]) ? (['L' => 'Putra', 'P' => 'Putri'][$siswa[$id]['jk']] ?? '').' · '.collect($siswa[$id]['urutan'])->take(2)->map(fn ($k) => $dimensi[$k] ?? $k)->implode(', ') : '';
    $minat = $metode === 'HOMOGEN';
@endphp
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section>
            <div class="nq-akd-filter" data-nq-tur="potensi-kelompok-atur">
                <label class="nq-akd-label"><span>Sesi KM</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="sesi"><option value="">Pilih sesi</option>@foreach ($pilihanSesi as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Kelas</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="kelas"><option value="">Pilih kelas</option>@foreach ($pilihanKelas as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Cara membagi</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="metode">@foreach (\App\Enums\MetodeGrouping::cases() as $m)<option value="{{ $m->value }}">{{ $m->getLabel() }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label" style="min-width: 7rem"><span>{{ $minat ? 'Jumlah kelompok (opsional)' : 'Jumlah kelompok' }}</span><x-filament::input.wrapper><x-filament::input type="number" min="1" max="40" wire:model="jumlah" /></x-filament::input.wrapper></label>
                @if ($minat)<label class="nq-akd-label" style="min-width: 7rem"><span>Kapasitas (opsional)</span><x-filament::input.wrapper><x-filament::input type="number" min="1" max="60" wire:model="kapasitas" /></x-filament::input.wrapper></label>@endif
                <div class="nq-pot-aksi">
                    <x-filament::button wire:click="bagi">Bagi kelompok</x-filament::button>
                    @if ($kelompok !== [] && ! $minat)<x-filament::button color="gray" wire:click="bagi(true)">Acak ulang</x-filament::button>@endif
                </div>
            </div>
            @if ($siswa !== [])<p class="nq-pot-redup" style="margin-top: .75rem">{{ count($siswa) }} {{ mb_strtolower(istilah('santri')) }} punya hasil di kelas ini.</p>@endif
        </x-filament::section>

        @if ($kelompok === [])
            <x-filament::section><x-nq.empty-state ikon="kosong" judul="Belum ada kelompok">Pilih sesi dan kelas, lalu tekan Bagi kelompok.</x-nq.empty-state></x-filament::section>
        @else
            <x-filament::section>
                <div class="nq-pot-kepala">
                    <label class="nq-akd-label"><span>Nama pembagian</span><x-filament::input.wrapper><x-filament::input wire:model="nama" maxlength="150" /></x-filament::input.wrapper></label>
                    <div class="nq-pot-aksi">
                        @if ($skor !== null)
                            <x-nq.status jenis="info">{{ $minat ? $skor['persen_teratas'].'% di minat teratasnya' : 'Keseimbangan '.$skor['skor_keseimbangan'].'/100' }}</x-nq.status>
                        @endif
                        @if ($disunting)<x-nq.status jenis="warn">Belum disimpan</x-nq.status>@endif
                        <x-filament::button wire:click="simpan" icon="heroicon-o-check" data-nq-tur="potensi-kelompok-simpan">Simpan</x-filament::button>
                        @if ($tersimpan !== null && ! $disunting && \App\Filament\Support\Aksi::bisa('potensi.cetak'))
                            @foreach (['xlsx' => 'Excel', 'csv' => 'CSV'] as $fmt => $l)<x-filament::button tag="a" color="gray" :href="route('filament.admin.potensi.grouping', [$tersimpan->id, $fmt])">{{ $l }}</x-filament::button>@endforeach
                        @endif
                    </div>
                </div>
                <div class="nq-pot-papan" style="margin-top: 1rem">
                    @foreach ($kelompok as $i => $k)
                        <section class="nq-pot-kelompok" wire:key="k-{{ $i }}">
                            <input class="nq-pot-judul-kelompok" wire:model.blur="kelompok.{{ $i }}.nama" maxlength="80" aria-label="Nama kelompok {{ $i + 1 }}">
                            <span class="nq-pot-redup">{{ count($k['anggota']) }} orang</span>
                            <ul>
                                @foreach ($k['anggota'] as $id)
                                    <li wire:key="a-{{ $id }}"><span>{{ $orang[$id] ?? '–' }}<small>{{ $ket($id) }}</small></span>
                                        <select aria-label="Pindahkan {{ $orang[$id] ?? '' }}" wire:change="pindah({{ $id }}, parseInt($event.target.value))">
                                            @foreach ($kelompok as $j => $x)<option value="{{ $j }}" @selected($j === $i)>{{ $x['nama'] }}</option>@endforeach
                                            @if ($minat)<option value="-1">Belum berkelompok</option>@endif
                                        </select></li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                    @if ($sisa !== [])
                        <section class="nq-pot-kelompok" wire:key="k-sisa">
                            <strong>Belum berkelompok</strong>
                            <ul>@foreach ($sisa as $id)<li wire:key="a-{{ $id }}"><span>{{ $orang[$id] ?? '–' }}<small>{{ $ket($id) }}</small></span>
                                <select aria-label="Pindahkan {{ $orang[$id] ?? '' }}" wire:change="pindah({{ $id }}, parseInt($event.target.value))"><option value="-1" selected>Pilih</option>@foreach ($kelompok as $j => $x)<option value="{{ $j }}">{{ $x['nama'] }}</option>@endforeach</select></li>@endforeach</ul>
                        </section>
                    @endif
                </div>
            </x-filament::section>
        @endif

        <div class="nq-an-grid">
            @if ($teksWa !== null)
                <x-filament::section heading="Ringkasan WhatsApp" description="Hanya nama dan kelompok, tanpa skor.">
                    <div x-data="{ salin: false }">
                        <textarea x-ref="wa" class="nq-pot-wa" readonly aria-label="Ringkasan WhatsApp">{{ $teksWa }}</textarea>
                        <x-filament::button color="gray" x-on:click="$refs.wa.select(); (navigator.clipboard ? navigator.clipboard.writeText($refs.wa.value) : Promise.resolve(document.execCommand('copy'))).then(() => { salin = true; setTimeout(() => salin = false, 2000) })"><span x-text="salin ? 'Tersalin' : 'Salin'">Salin</span></x-filament::button>
                    </div>
                </x-filament::section>
            @endif
            @if ($riwayat->isNotEmpty())
                <x-filament::section heading="Riwayat">
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Nama</th><th>Cara</th><th class="nq-akd-num">Kelompok</th><th>Disimpan</th></tr></thead>
                        <tbody>@foreach ($riwayat as $g)<tr wire:key="g-{{ $g->id }}"><td><button type="button" class="nq-pot-tautan" wire:click="muat({{ $g->id }})">{{ $g->nama }}</button></td><td>{{ $g->metode->getLabel() }}</td><td class="nq-akd-num">{{ $g->jml_kelompok }}</td><td>{{ $g->updated_at->translatedFormat('j M Y H.i') }}</td></tr>@endforeach</tbody></table></div>
                </x-filament::section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
