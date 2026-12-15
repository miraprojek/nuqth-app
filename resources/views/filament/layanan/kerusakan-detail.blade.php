{{-- Detail laporan kerusakan. Foto dilayani lewat unduhan tercatat (disk privat). --}}
@php use App\Filament\Resources\LaporanKerusakan\LaporanKerusakanResource as R; @endphp
<dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
    <div><dt class="text-gray-500">Ruang</dt><dd>{{ $r->ruang?->nama }} <span class="nq-kode text-gray-500">{{ $r->ruang?->kode }}</span></dd></div>
    <div><dt class="text-gray-500">Pelapor</dt><dd>{{ $pelapor }} · {{ $r->sumber === 'qr' ? 'via QR' : 'via panel' }}</dd></div>
    <div class="sm:col-span-2"><dt class="text-gray-500">Uraian</dt><dd class="whitespace-pre-line">{{ $r->uraian }}</dd></div>
    @if ($r->foto)
        <div class="sm:col-span-2"><dt class="text-gray-500">Foto</dt>
            <dd><a href="{{ route('filament.admin.layanan.foto-kerusakan', $r->id) }}" target="_blank" class="underline" style="color: var(--nuqth-primary)">Buka foto</a></dd></div>
    @endif
    @if ($r->catatan_penyelesaian)
        <div class="sm:col-span-2"><dt class="text-gray-500">Catatan penyelesaian</dt><dd class="whitespace-pre-line">{{ $r->catatan_penyelesaian }}</dd></div>
    @endif
    <div><dt class="text-gray-500">Biaya</dt><dd class="nq-angka">{{ R::rp($r->biaya) }}</dd></div>
    <div><dt class="text-gray-500">Selesai</dt><dd>{{ $r->selesai_pada?->translatedFormat('j F Y H:i') ?? '—' }}</dd></div>
</dl>
