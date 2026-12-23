<main class="tgs-halaman">
    <header class="tgs-kepala">
        <div>
            <h1>Angket Pengamatan</h1>
            <p>{{ $nama }}</p>
        </div>
        <a href="/admin" class="cbt-tombol">Panel</a>
    </header>
    @if (session('kabar'))<p class="tgs-kabar" role="status"><x-nq.status jenis="ok">{{ session('kabar') }}</x-nq.status></p>@endif

    @forelse ($daftar as $d)
        @php $selesai = collect($d['santri'])->filter(fn ($s) => $s['status'] === \App\Enums\StatusLembarPotensi::Selesai)->count(); @endphp
        <details class="cbt-kartu tgs-blok" @if ($loop->first) open @endif>
            <summary><h2>{{ $d['judul'] }} · {{ $d['sesi']->nama }}</h2><span class="tgs-redup nq-angka">{{ $selesai }}/{{ count($d['santri']) }} selesai</span></summary>
            <ul class="tgs-roster">
                @foreach ($d['santri'] as $s)
                    <li>
                        <div class="tgs-roster-nama pot-baris">
                            <strong>{{ $s['nama'] }}</strong>
                            @if ($s['status'] === \App\Enums\StatusLembarPotensi::Selesai)
                                <x-nq.status jenis="ok">Selesai</x-nq.status>
                            @elseif (! $s['izin'])
                                <x-nq.status jenis="warn">Menunggu persetujuan {{ mb_strtolower(istilah('wali')) }}</x-nq.status>
                            @else
                                <a class="cbt-tombol" href="{{ route('angket-guru.isi', [$d['sesi']->id, $s['id']]) }}" aria-label="Isi angket untuk {{ $s['nama'] }}">{{ $s['status'] === null ? 'Isi' : 'Lanjutkan '.$s['progres'].'%' }}</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </details>
    @empty
        <x-nq.empty-state ikon="centang" judul="Tidak ada angket">Angket pengamatan untuk kelas atau kamar Anda akan muncul di sini.</x-nq.empty-state>
    @endforelse
</main>
