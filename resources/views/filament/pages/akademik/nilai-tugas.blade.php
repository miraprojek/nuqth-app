<x-filament-panels::page>
    <div class="nq-akd">
        <div class="nq-akd-lembar">
            <div class="nq-akd-bilah">
                <div class="nq-akd-info">
                    <strong>{{ $mk->kelas?->nama }} · {{ $mk->mapel?->nama }}</strong>
                    <span>Tenggat {{ $tugas->tenggat?->translatedFormat('d M Y H.i') }}</span>
                </div>
            </div>
            @if ($tugas->instruksi)
                <div dir="auto" style="padding:.75rem 1rem; white-space:pre-wrap; border-bottom:1px solid var(--nuqth-border)">{{ \App\Support\Akademik\TeksSoal::html($tugas->instruksi) }}</div>
            @endif
            <form wire:submit="simpan">
                <div class="nq-akd-gulir">
                    <table class="nq-akd-tabel-biasa">
                        <thead>
                            <tr><th>{{ istilah('santri') }}</th><th>Dikumpulkan</th><th class="nq-akd-num">Nilai</th><th>Umpan balik</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($santri as $id => $s)
                                @php $k = $kumpul->get($id); @endphp
                                <tr wire:key="t-{{ $id }}">
                                    <td>{{ $s['nama'] }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $s['nis'] }}</span></td>
                                    <td>
                                        <label style="display:inline-flex; gap:.5rem; align-items:center">
                                            <x-filament::input.checkbox wire:model="baris.{{ $id }}.kumpul" />
                                            @if ($k?->terlambat)
                                                <x-nq.status jenis="warn">⏰ Terlambat</x-nq.status>
                                            @elseif ($k?->dikumpulkan_pada)
                                                <span style="font-size:.75rem; color:var(--nuqth-ink-muted)">{{ $k->dikumpulkan_pada->translatedFormat('d M H.i') }}</span>
                                            @endif
                                        </label>
                                    </td>
                                    <td class="nq-akd-num"><input type="text" inputmode="decimal" class="nq-akd-input-kecil nq-angka" wire:model="baris.{{ $id }}.nilai" placeholder="0–100" aria-label="Nilai {{ $s['nama'] }}"></td>
                                    <td><input type="text" dir="auto" class="nq-akd-input-kecil" style="width:100%; text-align:left" wire:model="baris.{{ $id }}.umpan_balik" maxlength="500" aria-label="Umpan balik {{ $s['nama'] }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="display:flex; justify-content:flex-end; gap:.75rem; padding:.75rem 1rem; border-top:1px solid var(--nuqth-border)">
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="simpan">Simpan</x-filament::button>
                </div>
            </form>
        </div>
    </div>
</x-filament-panels::page>
