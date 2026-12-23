@php($f = fn (float|int|null $n): string => $n === null ? '–' : \App\Support\Format\AngkaId::nilai($n, 0))
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
    @if ($p === null)
        <x-filament::section>
            <div class="nq-akd-filter">
                <label class="nq-akd-label"><span>Cari nama atau NIS</span><x-filament::input.wrapper><x-filament::input type="search" wire:model.live.debounce.400ms="cari" /></x-filament::input.wrapper></label>
                @if (\App\Filament\Support\Aksi::bisa('potensi.hasil_semua'))<label class="nq-akd-label"><span>Status</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="status"><option value="">Semua</option>@foreach (\App\Enums\StatusProfilPotensi::cases() as $c)<option value="{{ $c->value }}">{{ $c->getLabel() }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>@endif
            </div>
        </x-filament::section>
        <x-filament::section heading="Daftar profil" data-nq-tur="potensi-profil">
            @if ($daftar->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada profil">Profil muncul setelah disusun dan disetujui BK.</x-nq.empty-state>
            @else
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>Nama</th><th>Kelas</th><th>Periode</th><th>Profil belajar</th><th>Status</th></tr></thead>
                    <tbody>@foreach ($daftar as $x)
                        <tr wire:key="pr-{{ $x->id }}"><td><button type="button" class="nq-pot-tautan" wire:click="buka({{ $x->id }})">{{ $x->santri->nama }}</button><br><span class="nq-pot-redup nq-angka">{{ $x->santri->nis }}</span></td><td>{{ $x->santri->kelas?->nama ?? '–' }}</td>
                            <td>{{ $x->tahunAjaran->nama }} {{ $x->semester->getLabel() }}</td><td>{{ $x->ringkasan['km']['label_profil'] ?? '–' }}</td><td><x-nq.status :jenis="$x->disetujui() ? 'ok' : 'warn'">{{ $x->status->getLabel() }}</x-nq.status></td></tr>
                    @endforeach</tbody>
                </table></div>
                {{ $daftar->links() }}
            @endif
        </x-filament::section>
    @else
        <x-filament::section>
            <div class="nq-pot-kepala">
                <div>
                    <button type="button" class="nq-pot-tautan" wire:click="buka(null)">← Semua profil</button>
                    <h2 class="text-lg font-bold">{{ $p->santri->nama }}</h2>
                    <span class="nq-pot-redup">{{ $p->santri->nis }} · {{ $p->tahunAjaran->nama }} {{ $p->semester->getLabel() }}@if ($p->disetujui()) · disetujui {{ $p->disetujui_at?->translatedFormat('j F Y') }}@endif</span>
                </div>
                <div class="nq-pot-aksi">
                    <x-nq.status :jenis="$p->disetujui() ? 'ok' : 'warn'">{{ $p->status->getLabel() }}</x-nq.status>
                    @if ($iqAngka){{ $this->lihatIqAction }}@endif
                    {{-- Filament merender aksi tersembunyi sebagai tombol mati, jadi diperiksa dulu. --}}
                    @if ($this->susunUlangAction->isVisible()){{ $this->susunUlangAction }}@endif
                    @if (! $p->disetujui())@if ($this->setujuiAction->isVisible()){{ $this->setujuiAction }}@endif
                    @elseif (\App\Filament\Support\Aksi::bisa('potensi.cetak'))<x-filament::button tag="a" icon="heroicon-o-arrow-down-tray" :href="route('filament.admin.potensi.profil', $p->id)" target="_blank">Cetak PDF</x-filament::button>@endif
                </div>
            </div>
            @if (! isset($R['rekomendasi']))<p style="margin-top: .75rem"><x-nq.status jenis="warn">Sebagian sumber ditarik karena persetujuan dicabut. Susun ulang sebelum menyetujui.</x-nq.status></p>
            @elseif (! $p->disetujui())<p class="nq-pot-redup" style="margin-top: .75rem">Draf belum bisa dicetak dan belum terlihat oleh wali kelas maupun {{ mb_strtolower(istilah('wali')) }}.</p>@endif
        </x-filament::section>
        <div class="nq-an-grid">
            @foreach (['km' => 'Kecerdasan majemuk', 'eq' => 'Kecerdasan emosional (EQ)', 'sq' => 'Kecerdasan spiritual (SQ)'] as $j => $judul)
                @isset($R[$j])
                    <x-filament::section :heading="$judul" :description="$j === 'km' ? ($R[$j]['label_profil'] ?? null) : $R[$j]['kategori_total']">
                        <table class="nq-akd-tabel-biasa"><tbody>@foreach ($nama[$j] ?? [] as $k => $l)<tr><td>{{ $l }}</td><td style="width: 45%"><x-nq.progres :nilai="$R[$j]['persen'][$k] ?? 0" :label="$l" /></td><td class="nq-akd-num"><strong class="nq-angka">{{ $f($R[$j]['persen'][$k] ?? null) }}%</strong></td></tr>@endforeach</tbody></table>
                    </x-filament::section>
                @endisset
            @endforeach
            @isset($R['penalaran'])
                <x-filament::section heading="Skor Penalaran (bukan IQ)"><p><strong class="nq-angka">{{ $R['penalaran']['benar'] }} dari {{ $R['penalaran']['jumlah'] }}</strong> soal benar. {{ $R['penalaran']['persentil'] === null ? 'Norma kelompok belum tersedia.' : 'Persentil '.$f($R['penalaran']['persentil']).' pada kelompok '.$R['penalaran']['kelompok'].'.' }}</p></x-filament::section>
            @endisset
            @isset($R['iq'])
                <x-filament::section heading="Ringkasan dari psikolog"><p>{{ $R['iq']['ringkasan'] }}</p></x-filament::section>
            @endisset
        </div>
        <x-filament::section heading="Narasi terpadu"><div class="nq-pot-narasi">@foreach (['km', 'eq', 'sq', 'penalaran', 'penutup'] as $k)@isset($N[$k])<p>{{ $N[$k] }}</p>@endisset @endforeach<p class="nq-pot-redup">{{ $N['disclaimer'] ?? '' }}</p></div></x-filament::section>
        @if (array_filter($R['rekomendasi'] ?? []) !== [])
            <x-filament::section heading="Rekomendasi"><div class="nq-pot-narasi">@foreach (\App\Support\Potensi\SusunNarasiTerpadu::BIDANG as $k => $judul)@if (($R['rekomendasi'][$k] ?? []) !== [])<div><strong>{{ $judul }}</strong><ul style="list-style: disc; padding-left: 1.25rem">@foreach ($R['rekomendasi'][$k] as $t)<li>{{ $t }}</li>@endforeach</ul></div>@endif @endforeach</div></x-filament::section>
        @endif
    @endif
    </div>
</x-filament-panels::page>
