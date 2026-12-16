{{-- Riwayat versi SOP: versi berlaku di atas, versi lama tetap utuh. --}}
<div class="nq nq-dasbor">
    @foreach ($versi as $v)
        <x-filament::section :heading="'Versi '.$v->versi" :description="'Berlaku mulai '.$v->berlaku_mulai->translatedFormat('j F Y').($v->pengesah ? ' · disahkan '.$v->pengesah->name : '')" compact :collapsed="! $loop->first" collapsible>
            @if ($v->versi === $sop->versi_berlaku)
                <x-nq.status jenis="ok">Versi berlaku</x-nq.status>
            @endif
            @if ($v->catatan_perubahan)
                <p class="nq-bidang-ket">Perubahan: {{ $v->catatan_perubahan }}</p>
            @endif
            <div style="white-space: pre-line; margin-top: .5rem">{{ $v->isi }}</div>
        </x-filament::section>
    @endforeach
</div>
