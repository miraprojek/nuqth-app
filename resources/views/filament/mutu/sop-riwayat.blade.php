{{-- Riwayat versi SOP: versi berlaku di atas, versi lama tetap utuh. --}}
<div class="nq nq-dasbor">
    @if ($sop->alasan_cabut)
        <p><x-nq.status jenis="danger">Dicabut</x-nq.status> {{ $sop->alasan_cabut }}</p>
    @endif
    @foreach ($versi as $v)
        <x-filament::section :heading="'Versi '.$v->versi" :description="'Berlaku mulai '.$v->berlaku_mulai->translatedFormat('j F Y').($v->pengesah ? ' · disahkan '.$v->pengesah->name : '')" compact :collapsed="! $loop->first" collapsible>
            @if ($v->versi === $sop->versi_berlaku)
                <x-nq.status jenis="ok">Versi berlaku</x-nq.status>
            @endif
            @if ($v->catatan_perubahan)
                <p class="nq-bidang-ket">Perubahan: {{ $v->catatan_perubahan }}</p>
            @endif
            @if ($v->berkas)
                <p><x-filament::link :href="route('filament.admin.organisasi.sop', ['versi' => $v->id])" target="_blank" icon="heroicon-o-document-arrow-down">Buka berkas PDF</x-filament::link></p>
            @endif
            <div style="white-space: pre-line; margin-top: .5rem">{{ $v->isi }}</div>
        </x-filament::section>
    @endforeach
</div>
