@php $c = $getLivewire()->catatanTerbuka; @endphp
@if ($c !== null)
    <section class="nq-pb-rahasia" role="region" aria-label="Catatan konseling rahasia" wire:key="rahasia-{{ $c['id'] }}">
        <header class="nq-pb-kartu-kepala">
            <div>
                <x-nq.status jenis="warn">! Rahasia — pembukaan ini tercatat di audit</x-nq.status>
                <h2 class="nq-pb-judul">{{ $c['topik'] }}</h2>
            </div>
            <x-filament::button size="sm" color="gray" wire:click="tutupCatatan" icon="heroicon-o-eye-slash">Tutup catatan</x-filament::button>
        </header>
        <h3 class="nq-pb-subjudul">Catatan</h3>
        <p class="nq-pb-teks">{{ $c['catatan'] }}</p>
        @if (filled($c['tindak_lanjut']))
            <h3 class="nq-pb-subjudul">Rencana tindak lanjut</h3>
            <p class="nq-pb-teks">{{ $c['tindak_lanjut'] }}</p>
        @endif
    </section>
@endif
