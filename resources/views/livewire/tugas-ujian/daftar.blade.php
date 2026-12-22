<main class="tgs-halaman">
    <header class="tgs-kepala">
        <div>
            <h1>Tugas Ujian</h1>
            <p>{{ $nama }}</p>
        </div>
        <a href="/admin" class="cbt-tombol">Panel</a>
    </header>

    @if ($kabar)
        <p class="tgs-kabar" role="status"><x-nq.status :jenis="$kabar['jenis']">{{ $kabar['teks'] }}</x-nq.status></p>
    @endif

    @foreach ($penguji as $m)
        <article class="cbt-kartu tgs-tugas" wire:key="majelis-{{ $m['id'] }}">
            <div class="tgs-tugas-kepala">
                <strong>{{ $m['pos'] }} · {{ $m['mapel'] }}</strong>
                @if ($m['final'])<x-nq.status jenis="ok">Final</x-nq.status>@else<x-nq.status jenis="info">{{ $m['ketua'] ? 'Ketua penguji' : 'Penguji' }}</x-nq.status>@endif
            </div>
            <p class="tgs-redup">{{ $m['event'] }} · {{ $m['kelompok'] }}</p>
            <p class="nq-angka">{{ $m['tanggal']->translatedFormat('l, d F') }} · Sesi {{ $m['sesi'] }} · {{ $m['mulai']->format('H.i') }}–{{ $m['selesai']->format('H.i') }}</p>
            <div class="tgs-aksi"><a href="{{ route('tugas-ujian.majelis', $m['id']) }}" class="cbt-tombol cbt-tombol-utama">Buka Mode Penguji</a></div>
        </article>
    @endforeach

    @forelse ($pengawas as $t)
        <article class="cbt-kartu tgs-tugas" wire:key="tugas-{{ $t['id'] }}">
            <div class="tgs-tugas-kepala">
                <strong>{{ $t['ruang'] ?? 'Pengawas cadangan' }}</strong>
                @if ($t['hadir'])
                    <x-nq.status jenis="ok">Sudah check-in</x-nq.status>
                @elseif ($t['tanggal']->isToday())
                    <x-nq.status jenis="warn">Belum check-in</x-nq.status>
                @endif
            </div>
            <p class="tgs-redup">{{ $t['event'] }}</p>
            <p class="nq-angka">{{ $t['tanggal']->translatedFormat('l, d F') }} · Sesi {{ $t['sesi'] }}@if ($t['mulai']) · {{ $t['mulai']->format('H.i') }}–{{ $t['selesai']->format('H.i') }}@endif</p>
            <div class="tgs-aksi">
                @if (! $t['hadir'] && $t['tanggal']->isToday())
                    <button type="button" class="cbt-tombol" wire:click="hadir({{ $t['id'] }})" wire:loading.attr="disabled">Check-in hadir</button>
                @endif
                @if ($t['ruang_sesi_id'])
                    <a href="{{ route('tugas-ujian.ruang', $t['ruang_sesi_id']) }}" class="cbt-tombol cbt-tombol-utama">Buka Mode Pengawas</a>
                @endif
            </div>
        </article>
    @empty
        @if ($penguji === [])
        <x-nq.empty-state ikon="centang" judul="Tidak ada tugas ujian">Penugasan pengawas dan penguji akan muncul di sini.</x-nq.empty-state>
        @endif
    @endforelse
</main>
