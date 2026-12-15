{{-- Percakapan tiket: pertanyaan, jawaban AI (berlabel), balasan. Catatan internal hanya untuk petugas. --}}
<div class="space-y-3 text-sm">
    <div class="rounded-xl border border-gray-200 bg-white p-3">
        <p class="text-xs text-gray-500">{{ $t->pelapor?->name }} · {{ $t->created_at?->translatedFormat('j M Y H:i') }}</p>
        <p class="mt-1 whitespace-pre-line">{{ $t->isi }}</p>
    </div>
    @if ($t->ai_jawaban)
        <div class="rounded-xl border p-3" style="border-color: var(--nuqth-gold); background: var(--nuqth-gold-soft); color: var(--nuqth-ink)">
            <p class="text-xs font-semibold">✦ Jawaban AI · {{ $t->ai_yakin ? 'yakin' : 'tidak yakin — menunggu petugas' }}@if ($t->ai_membantu !== null) · {{ $t->ai_membantu ? 'dinilai membantu' : 'dinilai tidak membantu' }}@endif</p>
            <p class="mt-1 whitespace-pre-line">{{ $t->ai_jawaban }}</p>
        </div>
    @endif
    @foreach ($t->balasan->sortBy('id') as $b)
        @continue($b->internal && ! $petugas)
        @continue($b->dari_ai)
        <div class="rounded-xl border p-3 {{ $b->internal ? 'border-dashed border-gray-300 bg-gray-50' : 'border-gray-200 bg-white' }}">
            <p class="text-xs text-gray-500">{{ $b->user?->name ?? 'Sistem' }} · {{ $b->created_at?->translatedFormat('j M Y H:i') }}@if ($b->internal) · <strong>catatan internal</strong>@endif</p>
            <p class="mt-1 whitespace-pre-line">{{ $b->isi }}</p>
        </div>
    @endforeach
</div>
