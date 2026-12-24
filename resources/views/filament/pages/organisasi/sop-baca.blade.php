<div class="nq-ku">
    <p class="nq-ku-dampak-catatan">Berlaku mulai {{ $v->berlaku_mulai->translatedFormat('j F Y') }}@if ($v->pengesah) · disahkan {{ $v->pengesah->name }}@endif</p>
    @if ($sudah)
        <p><x-nq.status jenis="ok">Sudah Anda konfirmasi</x-nq.status></p>
    @endif
    @if ($v->catatan_perubahan)
        <p class="nq-ku-dampak-catatan">Perubahan: {{ $v->catatan_perubahan }}</p>
    @endif
    <div class="nq-org-isi">{{ $v->isi }}</div>
    @if ($v->berkas)
        <p><x-filament::link :href="route('filament.admin.organisasi.sop', ['versi' => $v->id])" target="_blank" icon="heroicon-o-document-arrow-down">Buka berkas PDF</x-filament::link></p>
    @endif
</div>
