<x-filament-panels::page>
    <div class="nq-ku">
        <x-filament::section>
            <div class="nq-ku-filter">
                <label><span>Dari</span>
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="dari" /></x-filament::input.wrapper>
                </label>
                <label><span>Sampai</span>
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="sampai" /></x-filament::input.wrapper>
                </label>
                <label><span>Unit</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="unitId">
                            <option value="">Konsolidasi yayasan</option>
                            @foreach ($unitPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label><span>Dana</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="dana">
                            <option value="">Semua dana</option>
                            @foreach ($danaPilihan as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>
            <div class="nq-ku-tab" role="group" aria-label="Pilih laporan" style="margin-top:0.875rem">
                @foreach ($daftar as $k => $judul)
                    <button type="button" wire:click="$set('jenis', '{{ $k }}')" aria-pressed="{{ $jenis === $k ? 'true' : 'false' }}">{{ $judul }}</button>
                @endforeach
            </div>
        </x-filament::section>

        <div class="nq-lap" wire:key="lap-{{ $jenis }}" wire:loading.class="opacity-60">
            <p class="nq-lap-judul">{{ $daftar[$jenis] }}</p>
            <p class="nq-lap-sub">{{ $filterObj->label() }}</p>
            @include('keuangan.laporan', ['jenis' => $jenis, 'd' => $d, 'filter' => $filterObj])
        </div>
    </div>
</x-filament-panels::page>
