{{-- Berkas & riwayat satu alumni (baca saja). --}}
<div class="nq" style="display:grid; gap:1.25rem">
    <section>
        <h3 style="font-weight:700">Berkas</h3>
        @forelse ($berkas as $b)
            <p><a class="fi-link" style="color:var(--nuqth-primary); font-weight:600" href="{{ route('filament.admin.ijazah.berkas', ['berkas' => $b->id]) }}" target="_blank" rel="noopener">{{ $b->judul }}</a> <small>{{ $b->jenis->getLabel() }} · {{ $b->created_at?->translatedFormat('j M Y') }}</small></p>
        @empty
            <p style="color:var(--nuqth-ink-muted)">Belum ada scan berkas.</p>
        @endforelse
    </section>
    <section>
        <h3 style="font-weight:700">Riwayat kuliah & kerja</h3>
        @forelse ($riwayat as $r)
            <p><strong>{{ $r->instansi }}</strong> <small>{{ $r->kegiatan->getLabel() }}{{ $r->bidang ? ' · '.$r->bidang : '' }} · {{ $r->mulai->format('Y') }}–{{ $r->selesai?->format('Y') ?? 'sekarang' }}{{ $r->sumber === 'portal' ? ' · diisi alumni' : '' }}</small></p>
        @empty
            <p style="color:var(--nuqth-ink-muted)">Belum ada riwayat.</p>
        @endforelse
    </section>
</div>
