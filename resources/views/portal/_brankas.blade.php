@foreach ($isi as $kelompok => $dokumen)
    <section class="nq-portal-kartu" aria-label="{{ $kelompok }}">
        <h2 class="nq-p-judul">{{ $kelompok }}</h2>
        <ul class="nq-p-daftar">
            @foreach ($dokumen as $d)
                <li class="nq-p-daftar-dua">
                    <div><strong>{{ $d['judul'] }}</strong><span class="nq-p-redup nq-p-ket">{{ $d['ket'] }}</span></div>
                    <a class="nq-p-tombol nq-p-tombol-kecil" href="{{ $d['url'] }}" target="_blank" rel="noopener" aria-label="Unduh {{ $d['judul'] }}, {{ $d['ket'] }}">{!! \App\Filament\Support\IkonGaris::svg('unduh') !!} Unduh</a>
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
