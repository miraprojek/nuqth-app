<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section>
            <div class="nq-pot-tab" data-nq-tur="potensi-teks">
                <button type="button" wire:click="$set('teks', '')" aria-pressed="{{ $kategori === null ? 'true' : 'false' }}">Instrumen</button>
                @foreach (\App\Filament\Pages\Pembinaan\InstrumenPotensi::KATEGORI as $k => $l)<button type="button" wire:click="pilihTeks('{{ $k }}')" aria-pressed="{{ $kategori === $k ? 'true' : 'false' }}">{{ $l }}</button>@endforeach
            </div>
        </x-filament::section>

        @if ($kategori !== null)
            <x-filament::section :heading="\App\Filament\Pages\Pembinaan\InstrumenPotensi::KATEGORI[$kategori]">
                <div class="nq-akd-filter">
                    @if (in_array($kategori, ['template_narasi', 'flag', 'disclaimer'], true))<label class="nq-akd-label"><span>Asesmen</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="jenis">@foreach (\App\Filament\Pages\Pembinaan\InstrumenPotensi::JENIS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>@endif
                    <label class="nq-akd-label"><span>Unit</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="unit">@foreach ($units as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label></div>
                @if ($kategori === 'aturan_silang')<p style="margin-bottom: 1rem">{{ $this->aturanAction }}</p>@endif
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Judul</th><th>Isi</th><th>Sumber</th><th></th></tr></thead>
                    <tbody>@foreach ($daftarTeks as $kunci => $t)<tr wire:key="t-{{ $t->id }}"><td>{{ $t->judul ?? $kunci }}</td><td>{{ $t->isi }}</td><td>{{ $t->unit_id === null ? 'Bawaan' : 'Unit' }}</td><td>{{ $kategori === 'aturan_silang' ? ($this->aturanAction)(['kunci' => $kunci]) : ($this->teksAction)(['kunci' => $kunci]) }}</td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @elseif ($i === null)
            <x-filament::section heading="Daftar instrumen">
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Kode</th><th>Nama</th><th>Diisi oleh</th><th>Milik</th><th class="nq-akd-num">Butir aktif</th><th>Status</th></tr></thead>
                    <tbody>@foreach ($daftar as $x)<tr wire:key="i-{{ $x->id }}"><td class="nq-kode">{{ $x->kode }}</td><td><button type="button" class="nq-pot-tautan" wire:click="$set('instrumenId', {{ $x->id }})">{{ $x->nama }}</button></td><td>{{ $x->responden->getLabel() }}</td><td>{{ $x->unit?->nama ?? 'Bawaan' }}</td><td class="nq-akd-num">{{ $x->butir_aktif }}/{{ $x->butir_count }}</td><td><x-nq.status :jenis="$x->aktif ? 'ok' : 'netral'">{{ $x->aktif ? 'Aktif' : 'Nonaktif' }}</x-nq.status> @if ($x->status_validasi === 'UJI_COBA')<x-nq.status jenis="warn">Uji coba</x-nq.status>@endif</td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @else
            <x-filament::section>
                <div class="nq-pot-kepala">
                    <div><button type="button" class="nq-pot-tautan" wire:click="$set('instrumenId', null)">← Semua instrumen</button><h2 class="text-lg font-bold">{{ $i->nama }}</h2>
                        <span class="nq-pot-redup">{{ $i->kode }} versi {{ $i->versi }} · {{ $i->status_validasi === 'UJI_COBA' ? 'Uji coba' : 'Baku' }} · {{ $i->unit?->nama ?? 'Bawaan' }} · {{ $i->metode_skor->getLabel() }}{{ $i->ambang_dominan === null ? '' : ' · ambang dominan '.\App\Support\Format\AngkaId::persen((float) $i->ambang_dominan, 0) }}</span></div>
                    <div class="nq-pot-aksi">@foreach (['pengaturan', 'bakukan', 'norma', 'salin'] as $a)@if ($this->{$a.'Action'}->isVisible()) {{ $this->{$a.'Action'} }} @endif @endforeach</div>
                </div>
                @unless ($ubah)<p class="nq-pot-redup" style="margin-top: .75rem">Instrumen bawaan hanya bisa dibaca. Salin untuk unit Anda bila ingin menyunting.</p>@endunless
                @if ($i->status_validasi === 'UJI_COBA')<p class="nq-pot-redup" style="margin-top: .75rem">Masih uji coba: butirnya perlu ditelaah BK dan {{ istilah('ustadz') }} sebelum hasilnya dipakai mengambil keputusan.</p>@endif
            </x-filament::section>
            @if ($mutu !== null && $mutu['n'] > 0)
                @php($alpha = str_starts_with($i->skala, 'LIKERT') ? "Cronbach's Alpha" : 'KR-20')
                <x-filament::section heading="Kualitas instrumen" :description="'Dari '.$mutu['n'].' lembar lengkap di semua sesi.'">
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Bidang</th><th class="nq-akd-num">{{ $alpha }}</th><th>Tafsir</th></tr></thead>
                        <tbody>@foreach ($mutu['dimensi'] as $m)<tr><td>{{ $m['nama'] }}</td><td class="nq-akd-num">{{ $m['kr20'] === null ? '–' : \App\Support\Format\AngkaId::nilai($m['kr20'], 2) }}</td><td>{{ $m['tafsir'] }}</td></tr>@endforeach</tbody></table></div>
                </x-filament::section>
            @endif
            @if ($i->dimensi->isNotEmpty())
                <x-filament::section heading="Dimensi">
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Kode</th><th>Nama</th><th>Gambaran</th><th></th></tr></thead>
                        <tbody>@foreach ($i->dimensi as $d)<tr wire:key="d-{{ $d->id }}"><td class="nq-kode">{{ $d->kode }}</td><td>{{ $d->nama }}</td><td>{{ $d->deskripsi['kekuatan'] ?? $d->deskripsi['pengertian'] ?? '–' }}</td><td>@if ($ubah)@if ($this->dimensiAction->isVisible()){{ ($this->dimensiAction)(['id' => $d->id]) }}@endif@endif</td></tr>@endforeach</tbody></table></div>
                </x-filament::section>
            @endif
            <x-filament::section heading="Butir pernyataan" :description="$i->jenis_analisis === 'KM' ? 'Kecerdasan tiap butir dikunci agar skor tetap sama dengan aplikasi KM lama.' : 'Bidang tiap butir dikunci. Butir uji coba bisa dinonaktifkan bila mutunya lemah.'">
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Kode</th><th>Pernyataan</th><th>Mengukur</th><th></th></tr></thead>
                    <tbody>@foreach ($i->butir as $b)<tr wire:key="b-{{ $b->id }}"><td class="nq-kode">{{ $b->kode_butir }}</td><td>{{ $b->teks }}</td><td>{{ $namaDimensi[$b->kode_dimensi] ?? $b->kode_dimensi }}</td><td>@unless ($b->aktif)<x-nq.status jenis="netral">Nonaktif</x-nq.status>@endunless @if ($ubah)@if ($this->butirAction->isVisible()){{ ($this->butirAction)(['id' => $b->id]) }}@endif @if ($this->pakaiAction->isVisible()){{ ($this->pakaiAction)(['id' => $b->id]) }}@endif@endif</td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
