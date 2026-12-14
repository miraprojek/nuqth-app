<x-filament-panels::page>
    <div class="nq-pb">
        <x-filament::section>
            <div class="nq-pb-filter">
                <label class="nq-pb-label"><span>Kelas</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="kelasId">
                            <option value="">—</option>
                            @foreach ($kelasPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                @if ($kamarPilihan !== [])
                    <label class="nq-pb-label"><span>atau Kamar</span>
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:model.live="kamarId">
                                <option value="">—</option>
                                @foreach ($kamarPilihan as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </label>
                @endif
                <label class="nq-pb-label nq-pb-label-kecil"><span>Tanggal</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" wire:model.live="tanggal" min="{{ $minTanggal }}" max="{{ today()->toDateString() }}" />
                    </x-filament::input.wrapper>
                </label>
            </div>
        </x-filament::section>

        @if ($santri->isEmpty())
            <x-nq.empty-state ikon="kalender" judul="Pilih kelas atau kamar">Centang kebiasaan baik yang dijalankan setiap {{ mb_strtolower(istilah('santri')) }} hari ini.</x-nq.empty-state>
        @else
            <div class="nq-pb-tabel-wadah">
                <table class="nq-pb-tabel nq-pb-kebiasaan">
                    <thead>
                        <tr>
                            <th>{{ istilah('santri') }}</th>
                            @foreach ($kebiasaan as $k)
                                <th class="nq-pb-tengah">
                                    @if ($bolehIsi)
                                        <button type="button" class="nq-pb-kepala-btn" wire:click="semua('{{ $k->value }}')" title="{{ $k->getLabel() }} — centang/kosongkan semua">
                                            <x-filament::icon :icon="$k->getIcon()" class="nq-pb-ikon" /> {{ $k->singkat() }}
                                        </button>
                                    @else
                                        <x-filament::icon :icon="$k->getIcon()" class="nq-pb-ikon" /> {{ $k->singkat() }}
                                    @endif
                                </th>
                            @endforeach
                            <th class="nq-pb-num">Hari ini</th>
                            <th class="nq-pb-num">Rata 7 hari</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($santri as $s)
                            @php $skor = count(array_filter($centang[$s->id] ?? [])); @endphp
                            <tr wire:key="kb-{{ $s->id }}">
                                <td>{{ $s->nama }}</td>
                                @foreach ($kebiasaan as $k)
                                    <td class="nq-pb-tengah">
                                        <input type="checkbox" class="nq-pb-centang" wire:model.live="centang.{{ $s->id }}.{{ $k->value }}" @disabled(! $bolehIsi) aria-label="{{ $k->getLabel() }} — {{ $s->nama }}">
                                    </td>
                                @endforeach
                                <td class="nq-pb-num nq-angka"><strong>{{ $skor }}</strong>/7</td>
                                <td class="nq-pb-num nq-angka">{{ isset($rata[$s->id]) ? number_format((float) $rata[$s->id], 1, ',', '.') : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($bolehIsi)
                <div class="nq-pb-simpan">
                    <span class="nq-pb-sub">Ketuk judul kolom untuk mencentang semua.</span>
                    <x-filament::button wire:click="simpan" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="simpan">Simpan jurnal</x-filament::button>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
