@extends('layouts.portal-akun')

@section('title', 'Angket potensi')

@section('isi')
    <section class="nq-portal-kartu" aria-labelledby="judul-angket" data-nq-tur="portal-potensi">
        <h1 id="judul-angket" class="nq-p-judul">{{ $konteks->isWali() ? 'Angket pengamatan orang tua' : 'Angket potensi' }}</h1>
        @if (session('kabar'))<p role="status"><x-nq.status jenis="ok">{{ session('kabar') }}</x-nq.status></p>@endif
        <ul class="nq-p-daftar">
            @forelse ($sesi as $s)
                <li class="nq-p-daftar-dua">
                    <div>
                        <strong>{{ $s['nama'] }}</strong>
                        <span class="nq-p-redup">{{ $s['instrumen'] }}{{ $s['selesai'] ? ' · dibuka sampai '.$s['selesai']->translatedFormat('j F Y H.i') : '' }}</span>
                    </div>
                    @if ($s['status'] === \App\Enums\StatusLembarPotensi::Selesai)
                        <x-nq.status jenis="ok">Selesai</x-nq.status>
                    @elseif ($s['jendela'] === 'BELUM_MULAI')
                        <x-nq.status jenis="info">Belum dibuka</x-nq.status>
                    @else
                        <a class="nq-p-tombol nq-p-tombol-kecil" href="{{ route('portal.potensi.isi', $s['id']) }}">{{ $s['status'] === null ? 'Mulai' : 'Lanjutkan '.$s['progres'].'%' }}</a>
                    @endif
                </li>
            @empty
                <li><x-nq.empty-state ikon="kosong">Belum ada angket yang dibuka.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>

    @foreach ($hasil as $h)
        @php $dim = $h->instrumen->dimensiPakai()->keyBy('kode'); @endphp
        <section class="nq-portal-kartu" aria-labelledby="hasil-{{ $h->id }}">
            <h2 id="hasil-{{ $h->id }}" class="nq-p-judul">{{ $h->label_profil ?? $h->instrumen->nama }}</h2>
            <span class="nq-p-redup">{{ $h->sesi->nama }} · {{ $h->dihitung_at->translatedFormat('j F Y') }}</span>
            @if ($h->dominan !== [])
                <p><x-nq.status jenis="ok">{{ $h->dasar_dominan === 'AMBANG' ? 'Menonjol' : 'Relatif tertinggi' }}</x-nq.status> {{ collect($h->dominan)->map(fn ($k) => $dim[$k]->nama ?? $k)->implode(', ') }}</p>
            @endif
            <ul class="pot-batang">
                @foreach ($h->urutan as $k)
                    <li><span>{{ $dim[$k]->nama ?? $k }}</span><strong class="nq-angka">{{ \App\Support\Format\AngkaId::persen($h->persen[$k], 0) }}</strong><div class="pot-bilah" aria-hidden="true"><span style="width: {{ (float) $h->persen[$k] }}%"></span></div></li>
                @endforeach
            </ul>
            <div class="pot-lebih">
                @isset($h->narasi['paragraf']['ringkasan'])<p>{{ $h->narasi['paragraf']['ringkasan'] }}</p>@endisset
                @if ($h->jenis_analisis === 'KM' && $h->dokumen_verifikasi_id !== null)
                    <a class="nq-p-tombol" href="{{ route('portal.potensi.pdf', $h->id) }}" target="_blank" rel="noopener"><x-nq.ikon nama="unduh" /> Unduh PDF Laporan</a>
                @endif
                <span class="nq-p-redup">{{ $h->instrumen->disclaimer }}</span>
            </div>
        </section>
    @endforeach
@endsection
