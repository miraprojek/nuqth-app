{{-- Jadwal bel per hari untuk satu profil. --}}
@php($perHari = $p->jadwal->sortBy('jam')->groupBy('hari'))
@if ($perHari->isEmpty())
    <x-nq.empty-state judul="Jadwal masih kosong">Gunakan "Atur jadwal" untuk menambah bel.</x-nq.empty-state>
@else
    <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
        @foreach ($hari as $no => $nama)
            @continue(! isset($perHari[$no]))
            <div class="rounded-xl border border-gray-200 p-3">
                <p class="mb-2 font-semibold">{{ $nama }}</p>
                <ul class="space-y-1">
                    @foreach ($perHari[$no] as $j)
                        <li class="flex items-center gap-3 {{ $j->aktif ? '' : 'opacity-50' }}">
                            <span class="nq-angka w-12 font-semibold">{{ substr($j->jam, 0, 5) }}</span>
                            <span class="flex-1">{{ $j->label }}</span>
                            <span class="text-xs text-gray-500">{{ $j->teks_tts ? '🗣 TTS' : ($j->suara?->nama ?? 'Suara bawaan') }}{{ $j->aktif ? '' : ' · nonaktif' }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
@endif
