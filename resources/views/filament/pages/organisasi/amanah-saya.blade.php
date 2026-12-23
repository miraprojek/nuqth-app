<x-filament-panels::page>
    <div class="nq-ku nq-sub">
        <section class="nq-org-bagian" aria-label="Jabatan saya" data-nq-tur="amanah-jabatan">
            <h2>Jabatan saya</h2>
            @forelse ($tugas as $t)
                <details class="nq-org-amanah" wire:key="tugas-{{ $t->id }}" @if ($loop->first) open @endif>
                    <summary>
                        <span><strong>{{ $t->jabatan->jabatan }}</strong>
                            <span class="nq-ku-dampak-catatan">{{ $t->jabatan->divisi?->nama ?? $t->masa->penerbit() }} · {{ $t->masa->nama }}@if ($t->nomor_sk) · SK {{ $t->nomor_sk }}@endif</span>
                        </span>
                        <x-nq.status :jenis="$t->is_utama ? 'zamrud' : 'info'">{{ $t->is_utama ? 'Jabatan utama' : 'Rangkap jabatan' }}</x-nq.status>
                    </summary>
                    @include('filament.pages.organisasi.tupoksi', ['j' => $t->jabatan])
                </details>
            @empty
                <x-nq.empty-state judul="Belum ada jabatan">Penugasan Anda di masa khidmat yang berjalan akan tampil di sini.</x-nq.empty-state>
            @endforelse
        </section>

        <section class="nq-org-bagian" aria-label="SOP yang harus dibaca" data-nq-tur="amanah-sop">
            <h2>SOP saya</h2>
            @if ($sop !== [])
                <p>
                    @if ($belum > 0)
                        <x-nq.status jenis="warn">{{ $belum }} SOP belum dibaca</x-nq.status>
                    @else
                        <x-nq.status jenis="ok">Semua SOP sudah dibaca</x-nq.status>
                    @endif
                </p>
            @endif
            @forelse ($sop as $s)
                <button type="button" class="nq-org-kartu nq-org-sop" wire:key="sop-{{ $s['versi_id'] }}" wire:click="mountAction('baca', { sop: {{ $s['id'] }}, versi: {{ $s['versi_id'] }} })">
                    <span><span class="nq-org-jabatan">{{ $s['judul'] }}</span> <span class="nq-ku-dampak-catatan"><span class="nq-kode">{{ $s['kode'] }}</span> · versi {{ $s['versi'] }}</span></span>
                    <x-nq.status :jenis="$s['belum'] ? 'warn' : 'ok'">{{ $s['belum'] ? 'Belum dibaca' : 'Sudah dibaca' }}</x-nq.status>
                </button>
            @empty
                <x-nq.empty-state judul="Belum ada SOP untuk Anda">SOP yang ditujukan ke jabatan, divisi, atau unit Anda akan tampil di sini.</x-nq.empty-state>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
