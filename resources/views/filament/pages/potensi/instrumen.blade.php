<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section>
            <div class="nq-pot-tab" data-nq-tur="potensi-teks">
                <button type="button" wire:click="$set('teks', '')" aria-pressed="{{ $kategori === null ? 'true' : 'false' }}">Instrumen</button>
                @foreach (\App\Filament\Pages\Pembinaan\InstrumenPotensi::KATEGORI as $k => $l)<button type="button" wire:click="$set('teks', '{{ $k }}')" aria-pressed="{{ $kategori === $k ? 'true' : 'false' }}">{{ $l }}</button>@endforeach
            </div>
        </x-filament::section>

        @if ($kategori !== null)
            <x-filament::section :heading="\App\Filament\Pages\Pembinaan\InstrumenPotensi::KATEGORI[$kategori]">
                <div class="nq-akd-filter"><label class="nq-akd-label"><span>Unit</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="unit">@foreach ($units as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label></div>
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Judul</th><th>Isi</th><th>Sumber</th><th></th></tr></thead>
                    <tbody>@foreach ($daftarTeks as $kunci => $t)<tr wire:key="t-{{ $t->id }}"><td>{{ $t->judul ?? $kunci }}</td><td>{{ $t->isi }}</td><td>{{ $t->unit_id === null ? 'Bawaan' : 'Unit' }}</td><td>{{ ($this->teksAction)(['kunci' => $kunci]) }}</td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @elseif ($i === null)
            <x-filament::section heading="Daftar instrumen">
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Kode</th><th>Nama</th><th>Diisi oleh</th><th>Milik</th><th class="nq-akd-num">Butir aktif</th><th>Status</th></tr></thead>
                    <tbody>@foreach ($daftar as $x)<tr wire:key="i-{{ $x->id }}"><td class="nq-kode">{{ $x->kode }}</td><td><button type="button" class="nq-pot-tautan" wire:click="$set('instrumenId', {{ $x->id }})">{{ $x->nama }}</button></td><td>{{ $x->responden->getLabel() }}</td><td>{{ $x->unit?->nama ?? 'Bawaan' }}</td><td class="nq-akd-num">{{ $x->butir_aktif }}/{{ $x->butir_count }}</td><td><x-nq.status :jenis="$x->aktif ? 'ok' : 'netral'">{{ $x->aktif ? 'Aktif' : 'Nonaktif' }}</x-nq.status></td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @else
            <x-filament::section>
                <div class="nq-pot-kepala">
                    <div><button type="button" class="nq-pot-tautan" wire:click="$set('instrumenId', null)">← Semua instrumen</button><h2 class="text-lg font-bold">{{ $i->nama }}</h2>
                        <span class="nq-pot-redup">{{ $i->kode }} · {{ $i->unit?->nama ?? 'Bawaan' }} · {{ $i->metode_skor->getLabel() }}{{ $i->ambang_dominan === null ? '' : ' · ambang dominan '.\App\Support\Format\AngkaId::persen((float) $i->ambang_dominan, 0) }}</span></div>
                    <div class="nq-pot-aksi">{{ $this->pengaturanAction }} {{ $this->salinAction }}</div>
                </div>
                @unless ($ubah)<p class="nq-pot-redup" style="margin-top: .75rem">Instrumen bawaan hanya bisa dibaca. Salin untuk unit Anda bila ingin menyunting.</p>@endunless
            </x-filament::section>
            @if ($i->dimensi->isNotEmpty())
                <x-filament::section heading="Dimensi">
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Kode</th><th>Nama</th><th>Kekuatan</th><th></th></tr></thead>
                        <tbody>@foreach ($i->dimensi as $d)<tr wire:key="d-{{ $d->id }}"><td class="nq-kode">{{ $d->kode }}</td><td>{{ $d->nama }}</td><td>{{ $d->deskripsi['kekuatan'] ?? '–' }}</td><td>@if ($ubah){{ ($this->dimensiAction)(['id' => $d->id]) }}@endif</td></tr>@endforeach</tbody></table></div>
                </x-filament::section>
            @endif
            <x-filament::section heading="Butir pernyataan" description="Kecerdasan tiap butir dikunci agar skor tetap sama dengan aplikasi KM lama.">
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th>Kode</th><th>Pernyataan</th><th>Mengukur</th><th></th></tr></thead>
                    <tbody>@foreach ($i->butir as $b)<tr wire:key="b-{{ $b->id }}"><td class="nq-kode">{{ $b->kode_butir }}</td><td>{{ $b->teks }}</td><td>{{ $namaDimensi[$b->kode_dimensi] ?? $b->kode_dimensi }}</td><td>@if ($ubah){{ ($this->butirAction)(['id' => $b->id]) }}@endif</td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
