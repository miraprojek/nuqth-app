<div class="nq-org-bagian">
    @foreach ($cetakan as $c)
        <div class="nq-org-kartu nq-org-sop" wire:key="cetak-{{ $c->id }}">
            <span><span class="nq-org-jabatan">{{ $c->jumlah }} surat</span> <span class="nq-ku-dampak-catatan nq-angka">{{ $c->created_at->translatedFormat('j M Y, H.i') }}</span></span>
            @if ($c->status === \App\Enums\StatusCetak::Selesai)
                <x-filament::button tag="a" size="sm" :href="route('filament.admin.surat.cetak', $c->id)" target="_blank">Buka PDF</x-filament::button>
            @elseif ($c->status === \App\Enums\StatusCetak::Gagal)
                <x-nq.status jenis="danger">Gagal, cetak ulang</x-nq.status>
            @else
                <x-nq.status jenis="warn">Sedang dibuat</x-nq.status>
            @endif
        </div>
    @endforeach
</div>
