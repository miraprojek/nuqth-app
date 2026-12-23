{{-- Satu jabatan beserta bawahannya; dipanggil berulang untuk tiap tingkat. --}}
<li>
    <button type="button" class="nq-org-kartu" wire:click="mountAction('tupoksi', { id: {{ $s['id'] }} })" aria-label="Lihat tupoksi {{ $s['jabatan'] }}">
        <span class="nq-org-jabatan">{{ $s['jabatan'] }}</span>
        @if ($s['lapor'])
            <span class="nq-org-lapor">Melapor ke {{ $s['lapor'] }}</span>
        @endif
        @foreach ($s['pejabat'] as $p)
            <span class="nq-org-orang">
                @if ($p['kosong'])
                    <span class="nq-org-kosong">{{ $p['nama'] }}</span>
                    <x-nq.status jenis="warn">Kosong</x-nq.status>
                @else
                    <span>{{ $p['nama'] }}</span>
                    @if ($p['rangkap'])
                        <x-nq.status jenis="info">{{ $p['utama'] ? 'Utama, merangkap' : 'Rangkap' }}</x-nq.status>
                    @endif
                @endif
            </span>
        @endforeach
    </button>
    @if ($s['bawahan'] !== [])
        <ul>
            @foreach ($s['bawahan'] as $b)
                @include('filament.pages.organisasi.simpul', ['s' => $b])
            @endforeach
        </ul>
    @endif
</li>
