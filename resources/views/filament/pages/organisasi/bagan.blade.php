<x-filament-panels::page>
    <div class="nq-ku nq-sub">
        @if ($masa === null)
            <x-nq.empty-state judul="Belum ada masa khidmat">Bagan tampil setelah masa khidmat dibuat dan pengurusnya ditugaskan.</x-nq.empty-state>
        @else
            <div class="nq-org-atas">
                <div class="nq-ku-filter" data-nq-tur="organisasi-masa">
                    <label><span>Masa khidmat</span>
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:model.live="masaId">
                                @foreach ($pilihan as $id => $nama)<option value="{{ $id }}" @selected($id === $masa->id)>{{ $nama }}</option>@endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </label>
                </div>
                <x-nq.ringkas-angka :label="$masa->penerbit()" :nilai="$terisi.'/'.$formasi" :ket="'posisi terisi · '.$masa->rentang()">
                    @if ($terisi < $formasi)
                        <x-nq.status jenis="warn">{{ $formasi - $terisi }} posisi menunggu SK susulan</x-nq.status>
                    @elseif ($formasi > 0)
                        <x-nq.status jenis="ok">Semua posisi terisi</x-nq.status>
                    @endif
                </x-nq.ringkas-angka>
            </div>

            @if ($bagan->isEmpty())
                <x-nq.empty-state judul="Belum ada jabatan">Isi divisi dan jabatan lebih dulu, lalu tugaskan pengurusnya.</x-nq.empty-state>
            @else
                <div class="nq-org" wire:loading.class="opacity-60" wire:target="masaId" data-nq-tur="organisasi-bagan">
                    @foreach ($bagan->partition('puncak') as $i => $tingkat)
                        @if ($tingkat->isNotEmpty())
                            <div @class(['nq-org-puncak' => $i === 0, 'nq-org-divisi' => $i === 1])>
                                @foreach ($tingkat as $k)
                                    <section class="nq-org-kelompok" wire:key="org-{{ $masa->id }}-{{ Str::slug($k['divisi']) }}" aria-label="{{ $k['divisi'] }}">
                                        <header><h2>{{ $k['divisi'] }}</h2><span class="nq-angka" aria-label="{{ $k['terisi'] }} dari {{ $k['formasi'] }} posisi terisi">{{ $k['terisi'] }}/{{ $k['formasi'] }}</span></header>
                                        <ul class="nq-org-pohon">
                                            @foreach ($k['simpul'] as $s)
                                                @include('filament.pages.organisasi.simpul', ['s' => $s])
                                            @endforeach
                                        </ul>
                                    </section>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
