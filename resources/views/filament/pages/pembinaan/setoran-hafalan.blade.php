@php use App\Support\Tahfidz\Mushaf; @endphp
<x-filament-panels::page>
    <div class="nq-pb">
        <x-filament::section>
            <div class="nq-pb-filter">
                <label class="nq-pb-label"><span>Halaqah</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="halaqahId">
                            <option value="">— pilih halaqah —</option>
                            @foreach ($halaqahPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="nq-pb-label nq-pb-label-kecil"><span>Tanggal</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" wire:model.live="tanggal" max="{{ today()->toDateString() }}" />
                    </x-filament::input.wrapper>
                </label>
            </div>
            <div class="nq-pb-chip" role="radiogroup" aria-label="Jenis setoran">
                @foreach ($jenisPilihan as $v => $label)
                    <button type="button" role="radio" wire:click="$set('jenis', '{{ $v }}')" @class(['nq-pb-chip-btn', 'nq-aktif' => $jenis === $v]) aria-checked="{{ $jenis === $v ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </x-filament::section>

        @if ($halaqahId === null)
            <x-nq.empty-state ikon="orang" judul="Pilih halaqah">Daftar {{ mb_strtolower(istilah('santri')) }} anggota halaqah akan tampil untuk dicatat setorannya.</x-nq.empty-state>
        @elseif ($anggota->isEmpty())
            <x-nq.empty-state ikon="orang" judul="Halaqah belum punya anggota">Atur anggota di menu Halaqah terlebih dahulu.</x-nq.empty-state>
        @else
            <form wire:submit="simpan" class="nq-pb-setoran-form" x-data>
                <datalist id="nq-surah">
                    @foreach ($surah as $no => $label)<option value="{{ $no }}">{{ $label }}</option>@endforeach
                </datalist>
                @foreach ($anggota as $a)
                    @php $sid = $a->santri_id; $c = $capaian->get($sid); @endphp
                    <fieldset class="nq-pb-baris @if (isset($galat[$sid])) nq-pb-baris-salah @endif" wire:key="setor-{{ $sid }}">
                        <legend class="nq-pb-baris-nama">
                            {{ $a->santri->nama }}
                            <span class="nq-pb-sub"><span class="nq-angka">{{ $c->juz_penuh ?? 0 }}</span> juz penuh · <span class="nq-angka">{{ number_format($c->ayat_hafal ?? 0, 0, ',', '.') }}</span> ayat</span>
                        </legend>
                        <div class="nq-pb-rentang">
                            <label><span>Surah awal</span><input class="nq-pb-input nq-angka" type="number" min="1" max="114" list="nq-surah" wire:model.blur="isian.{{ $sid }}.surah_awal" inputmode="numeric"></label>
                            <label><span>Ayat</span><input class="nq-pb-input nq-angka" type="number" min="1" wire:model.blur="isian.{{ $sid }}.ayat_awal" inputmode="numeric"></label>
                            <label><span>Surah akhir</span><input class="nq-pb-input nq-angka" type="number" min="1" max="114" list="nq-surah" wire:model.blur="isian.{{ $sid }}.surah_akhir" inputmode="numeric"></label>
                            <label><span>Ayat</span><input class="nq-pb-input nq-angka" type="number" min="1" wire:model.blur="isian.{{ $sid }}.ayat_akhir" inputmode="numeric"></label>
                            <label><span>Kelancaran</span><input class="nq-pb-input nq-angka" type="number" min="0" max="100" wire:model.blur="isian.{{ $sid }}.nilai_kelancaran" inputmode="numeric"></label>
                            <label><span>Tajwid</span><input class="nq-pb-input nq-angka" type="number" min="0" max="100" wire:model.blur="isian.{{ $sid }}.nilai_tajwid" inputmode="numeric"></label>
                        </div>
                        @php $sa = (int) ($isian[$sid]['surah_awal'] ?? 0); @endphp
                        @if ($sa >= 1 && $sa <= 114)
                            <p class="nq-pb-surah-baris"><x-nq.arab>{{ Mushaf::surah($sa)['nama_arab'] }}</x-nq.arab> <span class="nq-pb-sub">{{ Mushaf::surah($sa)['nama_latin'] }} · <span class="nq-angka">{{ Mushaf::jumlahAyat($sa) }}</span> ayat</span></p>
                        @endif
                        @if ($perekam)
                            <x-nq.perekam wire:key="rekam-baris-{{ $sid }}-{{ $putaran }}" :berkas="'audio.'.$sid" :durasi="'durasi.'.$sid" :label="'Rekaman setoran '.$a->santri->nama" />
                        @endif
                        @if (isset($galat[$sid]))
                            <p class="nq-pb-galat" role="alert">✗ {{ $galat[$sid] }}</p>
                        @endif
                    </fieldset>
                @endforeach
                <div class="nq-pb-simpan">
                    <span class="nq-pb-sub">Baris tanpa "ayat akhir" dilewati. Nilai lulus ≥ <span class="nq-angka">{{ $nilaiLulus }}</span>. <span x-show="$store.nqRekam.sibuk > 0" x-cloak>Tunggu rekaman selesai diunggah.</span></span>
                    <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="simpan" x-bind:disabled="$store.nqRekam.sibuk > 0">Simpan setoran</x-filament::button>
                </div>
            </form>

            <x-filament::section heading="Setoran tercatat pada tanggal ini">
                @forelse ($riwayat as $s)
                    <div class="nq-pb-setoran" wire:key="riw-{{ $s->id }}">
                        <x-nq.arab class="nq-pb-surah">{{ Mushaf::surah($s->surah_awal)['nama_arab'] ?? '' }}</x-nq.arab>
                        <div>
                            <strong>{{ $s->santri?->nama }}</strong>
                            <span class="nq-pb-sub">{{ $s->jenis->getLabel() }} · {{ $s->rentang() }} · <span class="nq-angka">{{ $s->jumlah_ayat }}</span> ayat</span>
                        </div>
                        <x-nq.status :jenis="$s->lulus ? 'ok' : 'danger'">{{ $s->predikat }}</x-nq.status>
                        {{ ($this->batalkanAction)(['id' => $s->id]) }}
                        @include('filament.pages.pembinaan._audio-setoran')
                    </div>
                @empty
                    <x-nq.empty-state ikon="kalender">Belum ada setoran pada tanggal ini.</x-nq.empty-state>
                @endforelse
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
