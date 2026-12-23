{{-- Pemutar dan perekam satu setoran tercatat. Butuh $s (dengan relasi audio) dan $bisaRekam (id setoran yang boleh direkam). --}}
@php $boleh = in_array($s->id, $bisaRekam, true); @endphp
@if ($s->audio !== null || $boleh)
    <div class="nq-pb-audio">
        @if ($s->audio !== null)
            <x-nq.pemutar-audio wire:key="putar-{{ $s->audio->id }}" :url="route('filament.admin.pembinaan.audio-setoran', $s->id).'?v='.$s->audio->id" :durasi="$s->audio->durasi()" :label="'Rekaman setoran '.$s->rentang()" />
        @endif
        @if ($boleh)
            @if ($rekamId === $s->id)
                <x-nq.perekam wire:key="rekam-{{ $s->id }}" berkas="audioBaru" durasi="durasiBaru" simpan="simpanRekaman" :label="'Rekaman setoran '.$s->rentang()" />
                <button type="button" class="nq-rekam-btn" wire:click="bukaPerekam(null)">Tutup perekam</button>
            @else
                <button type="button" class="nq-rekam-btn" wire:click="bukaPerekam({{ $s->id }})">{{ $s->audio === null ? 'Tambah rekaman' : 'Ganti rekaman' }}</button>
                @if ($s->audio !== null){{ ($this->hapusAudioAction)(['id' => $s->audio->id]) }}@endif
            @endif
        @endif
    </div>
@endif
