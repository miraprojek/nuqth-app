{{-- Rantai disposisi berjenjang: $disposisi dikelompokkan per induk_id ('' = dari pimpinan). --}}
<ul class="nq-org-bagian" style="{{ $induk === '' ? '' : 'padding-left: 1rem; border-left: 2px solid var(--nuqth-border)' }}">
    @foreach ($disposisi->get($induk, []) as $d)
        <li class="nq-org-bagian" style="gap: 0.25rem">
            <span class="nq-org-orang"><span><strong>{{ $d->kepada?->name ?? '–' }}</strong>@if ($d->divisi) ({{ $d->divisi->nama }})@endif <span class="nq-ku-dampak-catatan">dari {{ $d->dari?->name ?? '–' }}</span></span>
                <x-nq.status :jenis="$d->status === \App\Enums\StatusLayanan::Selesai ? 'ok' : 'warn'">{{ $d->status->getLabel() }}</x-nq.status></span>
            <span>{{ $d->instruksi }}</span>
            <span class="nq-ku-dampak-catatan">{{ $d->batas_waktu ? 'Batas waktu '.$d->batas_waktu->translatedFormat('j F Y') : 'Tanpa batas waktu' }}@if ($d->catatan_tindak) · Tindak lanjut: {{ $d->catatan_tindak }}@endif</span>
            @if ($disposisi->has($d->id)) @include('filament.pages.surat.rantai', ['disposisi' => $disposisi, 'induk' => $d->id]) @endif
        </li>
    @endforeach
</ul>
