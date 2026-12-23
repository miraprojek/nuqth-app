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
                    @elseif (! $s['izin'])
                        <x-nq.status jenis="warn">Menunggu persetujuan {{ mb_strtolower(istilah('wali')) }}</x-nq.status>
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

    @if ($konteks->isWali() && $santri !== null)
        @php
            $disetujui = $izin->cakupan ?? [];
        @endphp
        <section class="nq-portal-kartu" id="persetujuan" aria-labelledby="judul-persetujuan" data-nq-tur="portal-persetujuan">
            <h2 id="judul-persetujuan" class="nq-p-judul">Persetujuan asesmen</h2>
            <p>Asesmen di bawah ini hanya dilakukan bila Bapak/Ibu mengizinkan. Hasilnya bahan pembinaan bagi guru BK, wali kelas, dan pembina asrama. Angka IQ hanya dibuka guru BK, psikolog, dan pimpinan. Izin bisa ditarik kapan saja.</p>
            <ul class="nq-p-daftar">
                @foreach (\App\Support\Potensi\PersetujuanPotensi::CAKUPAN as $kode => $nama)
                    <li class="nq-p-daftar-dua"><strong>{{ $nama }}</strong>@if (in_array($kode, $disetujui, true))<x-nq.status jenis="ok">Diizinkan</x-nq.status>@else<x-nq.status jenis="netral">Belum diizinkan</x-nq.status>@endif</li>
                @endforeach
            </ul>
            @error('cakupan') <span class="nq-p-galat">{{ $message }}</span> @enderror
            @if (count($disetujui) < count(\App\Support\Potensi\PersetujuanPotensi::CAKUPAN))
                <form method="POST" action="{{ route('portal.potensi.setujui') }}" class="nq-p-form">
                    @csrf
                    @foreach (array_diff_key(\App\Support\Potensi\PersetujuanPotensi::CAKUPAN, array_flip($disetujui)) as $kode => $nama)
                        <label class="pot-izin"><input type="checkbox" name="cakupan[]" value="{{ $kode }}"> <span>{{ $nama }}</span></label>
                    @endforeach
                    <button type="submit" class="nq-p-tombol">Saya mengizinkan</button>
                </form>
            @endif
            @if ($disetujui !== [])
                <details class="pot-cabut">
                    <summary>Cabut izin</summary>
                    <form method="POST" action="{{ route('portal.potensi.cabut') }}" class="nq-p-form">
                        @csrf
                        <span class="nq-p-redup">Hasil terkait langsung disembunyikan dari semua pembaca, tetapi tidak dihapus. Izin bisa diberikan lagi.</span>
                        @foreach ($disetujui as $kode)
                            <label class="pot-izin"><input type="checkbox" name="cakupan[]" value="{{ $kode }}"> <span>{{ \App\Support\Potensi\PersetujuanPotensi::CAKUPAN[$kode] ?? $kode }}</span></label>
                        @endforeach
                        <label>Alasan<textarea name="alasan" rows="2" minlength="5" maxlength="200" required>{{ old('alasan') }}</textarea></label>
                        @error('alasan') <span class="nq-p-galat">{{ $message }}</span> @enderror
                        <button type="submit" class="nq-p-tombol">Cabut izin</button>
                    </form>
                </details>
            @endif
        </section>
    @endif

    @foreach ($profil as $p)
        <section class="nq-portal-kartu" aria-labelledby="profil-{{ $p->id }}">
            <h2 id="profil-{{ $p->id }}" class="nq-p-judul">Profil Potensi Terpadu</h2>
            <span class="nq-p-redup">{{ $p->tahunAjaran->nama }} {{ $p->semester->getLabel() }} · disetujui BK {{ $p->disetujui_at?->translatedFormat('j F Y') }}</span>
            {{-- Hanya bagian yang boleh dibaca wali; penalaran dan IQ tidak ditampilkan di layar. --}}
            @foreach (['km', 'eq', 'sq', 'penutup'] as $k)@isset($p->narasi_terpadu[$k])<p>{{ $p->narasi_terpadu[$k] }}</p>@endisset @endforeach
            <a class="nq-p-tombol" href="{{ route('portal.potensi.profil', $p->id) }}" target="_blank" rel="noopener"><x-nq.ikon nama="unduh" /> Unduh PDF Profil</a>
            <span class="nq-p-redup">{{ $p->narasi_terpadu['disclaimer'] ?? '' }}</span>
        </section>
    @endforeach

    @foreach ($hasil as $h)
        @php
            $dim = $h->instrumen->dimensiPakai()->keyBy('kode');
            $label = \App\Support\Potensi\LabelPotensi::peta($h->instrumen);
        @endphp
        <section class="nq-portal-kartu" aria-labelledby="hasil-{{ $h->id }}">
            <h2 id="hasil-{{ $h->id }}" class="nq-p-judul">{{ $h->jenis_analisis === 'PENALARAN' ? 'Skor Penalaran (bukan IQ)' : ($h->label_profil ?? $h->instrumen->nama) }}</h2>
            <span class="nq-p-redup">{{ $h->sesi->nama }} · {{ $h->dihitung_at->translatedFormat('j F Y') }}</span>
            @if ($h->jenis_analisis === 'PENALARAN')
                <p><strong class="nq-angka">{{ (int) $h->skor_total }}</strong> jawaban benar. {{ $h->persentil === null ? 'Norma belum tersedia, jadi skor ini belum bisa dibandingkan.' : 'Persentil '.\App\Support\Format\AngkaId::nilai($h->persentil, 0).' di antara teman setingkat.' }}</p>
            @elseif ($h->jenis_analisis !== 'KM' && $h->dominan !== [])
                <p><x-nq.status jenis="ok">Kekuatan utama</x-nq.status> {{ collect($h->dominan)->map(fn ($k) => $dim[$k]->nama ?? $k)->implode(', ') }}</p>
            @elseif ($h->dominan !== [])
                <p><x-nq.status jenis="ok">{{ $h->dasar_dominan === 'AMBANG' ? 'Menonjol' : 'Relatif tertinggi' }}</x-nq.status> {{ collect($h->dominan)->map(fn ($k) => $dim[$k]->nama ?? $k)->implode(', ') }}</p>
            @endif
            <ul class="pot-batang">
                @foreach ($h->urutan as $k)
                    <li><span>{{ $dim[$k]->nama ?? $k }}@if (in_array($h->jenis_analisis, ['EQ', 'SQ'], true)) <small class="nq-p-redup">{{ $label($h->kategori[$k] ?? '') }}</small>@endif</span><strong class="nq-angka">{{ \App\Support\Format\AngkaId::persen($h->persen[$k], 0) }}</strong><div class="pot-bilah" aria-hidden="true"><span style="width: {{ (float) $h->persen[$k] }}%"></span></div></li>
                @endforeach
            </ul>
            <div class="pot-lebih">
                @isset($h->narasi['paragraf']['ringkasan'])<p>{{ $h->narasi['paragraf']['ringkasan'] }}</p>@endisset
                @if (isset($h->narasi['paragraf']['pengembangan']) && $h->jenis_analisis !== 'KM')<p>{{ $h->narasi['paragraf']['pengembangan'] }}</p>@endif
                @if ($h->dokumen_verifikasi_id !== null)
                    <a class="nq-p-tombol" href="{{ route('portal.potensi.pdf', $h->id) }}" target="_blank" rel="noopener"><x-nq.ikon nama="unduh" /> Unduh PDF Laporan</a>
                @endif
                <span class="nq-p-redup">{{ $h->instrumen->disclaimer }}</span>
            </div>
        </section>
    @endforeach
@endsection
