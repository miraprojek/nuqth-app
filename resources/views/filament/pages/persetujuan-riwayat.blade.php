<div class="space-y-2 text-sm">
    @forelse ($riwayat as $r)
        <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <strong>{{ $r->jenis->getLabel() }}: {{ $r->status->getLabel() }}</strong>
                <span class="text-gray-500">{{ $r->berlaku_pada?->format('d/m/Y') ?? $r->created_at->format('d/m/Y') }}</span>
            </div>
            <div class="text-gray-500">
                {{ $r->cara->getLabel() }}@if ($r->wali) · {{ $r->wali->nama }}@endif · dicatat {{ $r->pencatat?->name ?? 'sistem' }}
            </div>
            @if ($r->catatan)<div class="mt-1">{{ $r->catatan }}</div>@endif
        </div>
    @empty
        <p class="text-gray-500">Belum ada catatan persetujuan.</p>
    @endforelse
</div>
