<x-filament-panels::page>

    <div class="nq">
        <div class="nq-redup" style="margin-bottom:.75rem">
            Ditandai bila dalam 30 hari terakhir: alpa ≥ {{ $ambang['alpa'] }} hari, alpa {{ $ambang['beruntun'] }} hari efektif berturut-turut,
            atau hadir harian tetapi alpa di ≥ {{ $ambang['sesi'] }} jam pelajaran. Ambang diatur di Pengaturan Pondok → Kehadiran.
        </div>

        <div class="nq-daftar" style="gap:.5rem">
            @forelse ($baris as $b)
                <div class="nq-baris">
                    <div class="nq-kartu-atas" style="flex-wrap:wrap">
                        <div>
                            <div class="nq-nama">
                                @if ($bolehLihatSantri)
                                    <a href="{{ $urlSantri($b['santri_id']) }}" style="text-decoration:underline">{{ $b['nama'] }}</a>
                                @else
                                    {{ $b['nama'] }}
                                @endif
                            </div>
                            <div class="nq-redup">{{ $b['nis'] }} · {{ $b['kelas'] }}</div>
                        </div>
                        <div style="display:flex; gap:.35rem; flex-wrap:wrap">
                            <span class="nq-lencana nq-l-merah">Alpa {{ $b['alpa'] }}</span>
                            @if ($b['alpa_beruntun'] >= 2)<span class="nq-lencana nq-l-kuning">Beruntun {{ $b['alpa_beruntun'] }}</span>@endif
                            @if ($b['bolos_sesi'] > 0)<span class="nq-lencana nq-l-kuning">Bolos jam {{ $b['bolos_sesi'] }}</span>@endif
                        </div>
                    </div>
                    <ul style="margin:.4rem 0 0 1.1rem; list-style:disc; font-size:.85rem">
                        @foreach ($b['alasan'] as $a)<li>{{ $a }}</li>@endforeach
                    </ul>
                </div>
            @empty
                <x-nq.empty-state ikon="centang" judul="Tidak ada pola bolos">Tidak ada {{ mb_strtolower(istilah('santri')) }} berpola bolos dalam 30 hari terakhir.</x-nq.empty-state>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
