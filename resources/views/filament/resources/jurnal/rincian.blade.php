{{-- Rincian satu jurnal: foto berstempel, GPS, rencana ajar, butir silabus, ketercapaian. --}}
<div class="nq-jurnal-rincian">
    @if ($urlFoto)
        <img src="{{ $urlFoto }}" alt="Foto kelas {{ $jurnal->rombel() }}" loading="lazy">
    @else
        <x-nq.empty-state ikon="kamera" judul="Tanpa foto">Jurnal ini disimpan tanpa foto kelas.</x-nq.empty-state>
    @endif
    <div class="nq-op-meta">
        <x-nq.rumpun :nilai="$jurnal->jadwal->mapelKelas->mapel->rumpun" />
        <span>Rombel <strong>{{ $jurnal->rombel() }}</strong></span>
        @if ($jurnal->ketercapaian)<x-nq.status :jenis="$jurnal->ketercapaian->status()">{{ $jurnal->ketercapaian->getLabel() }}</x-nq.status>@endif
        @if ($jurnal->tanpaGps())<x-nq.status jenis="warn">GPS tidak tersedia</x-nq.status>@endif
        @if ($jurnal->jarak_m !== null)<span>Jarak ke pondok <strong class="nq-angka">{{ \App\Support\Akademik\StempelFoto::meter($jurnal->jarak_m) }}</strong></span>@endif
        @if ($jurnal->foto_waktu)<span>Foto diterima <strong class="nq-angka">{{ $jurnal->foto_waktu->format('d/m/Y H:i:s') }}</strong></span>@endif
    </div>
    @if ($jurnal->rencanaAjar)<p><strong>Rencana ajar:</strong> <bdi>{{ $jurnal->rencanaAjar->judul }}</bdi></p>@endif
    <x-nq.materi :teks="$jurnal->materi" />
    @if ($jurnal->butir->isNotEmpty())
        <ol class="nq-silabus-butir">@foreach ($jurnal->butir as $b)<li><x-nq.materi :teks="$b->materi" /></li>@endforeach</ol>
    @endif
    @if ($jurnal->catatan)<p class="nq-op-redup">{{ $jurnal->catatan }}</p>@endif
</div>
