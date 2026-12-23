@php use App\Queries\Koperasi\LaporanKoperasi; use App\Accounting\Rupiah; @endphp
<x-filament-panels::page>
    <div class="nq-ku">
        <x-filament::section>
            <div class="nq-ku-filter">
                <label><span>Dari</span><x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="dari" /></x-filament::input.wrapper></label>
                <label><span>Sampai</span><x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="sampai" /></x-filament::input.wrapper></label>
                <label><span>Unit</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="unitId">
                            @if ($semuaUnit)<option value="">Semua unit</option>@endif
                            @foreach ($units as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label><span>Outlet</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="outletId">
                            <option value="">Semua outlet</option>
                            @foreach ($outlets as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            </div>
        </x-filament::section>

        <dl class="nq-ku-dampak-daftar" aria-label="Ringkasan">
            @foreach ($l['angka'] as [$label, $nilai])
                <div><dt>{{ $label }}</dt><dd @class(['nq-angka', 'nq-ku-negatif' => $nilai < 0])>{{ Rupiah::format($nilai) }}</dd></div>
            @endforeach
        </dl>

        @foreach ($l['tabel'] as $t)
            <section class="nq-lap" wire:key="lap-{{ Str::slug($t['judul']) }}" wire:loading.class="opacity-60" aria-label="{{ $t['judul'] }}">
                <h2 class="nq-lap-judul">{{ $t['judul'] }}</h2>
                <p class="nq-lap-sub">{{ $l['periode'] }} · {{ $l['cakupan'] }}</p>
                @if ($t['baris'] === [])
                    <p class="nq-ku-dampak-catatan">Belum ada data pada saringan ini.</p>
                @else
                    <table class="nq-lap-tabel">
                        <thead><tr>@foreach ($t['kolom'] as [$nama, $jenis])<th @class(['nq-lap-n' => $jenis !== 'teks'])>{{ $nama }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($t['baris'] as $b)
                                <tr>@foreach ($b as $i => $v)<td @class(['nq-lap-n' => $t['kolom'][$i][1] !== 'teks'])>{{ LaporanKoperasi::sel($v, $t['kolom'][$i][1]) }}</td>@endforeach</tr>
                            @endforeach
                            @if ($t['total'])
                                <tr class="nq-lap-total">@foreach ($t['total'] as $i => $v)<td @class(['nq-lap-n' => $t['kolom'][$i][1] !== 'teks'])>{{ LaporanKoperasi::sel($v, $t['kolom'][$i][1]) }}</td>@endforeach</tr>
                            @endif
                        </tbody>
                    </table>
                @endif
                @if ($t['catatan'])<p class="nq-ku-dampak-catatan nq-lap-cek">{{ $t['catatan'] }}</p>@endif
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
