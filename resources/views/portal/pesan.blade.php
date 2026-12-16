@extends('layouts.portal-akun')

@section('title', 'Pesan & pengumuman')

@section('isi')
    @php($jenisTiket = ['baru' => 'warn', 'dijawab' => 'info', 'diproses' => 'info', 'selesai' => 'ok', 'ditutup' => 'netral'])
    <section class="nq-portal-kartu nq-p-lebar" aria-labelledby="judul-pengumuman">
        <h1 id="judul-pengumuman" class="nq-p-judul">Pengumuman</h1>
        @forelse ($pengumuman as $p)
            <article class="nq-p-pengumuman">
                <h2>{{ $p->judul }}</h2>
                <time datetime="{{ $p->dikirim_pada?->toDateString() }}">{{ $p->dikirim_pada?->translatedFormat('j M Y') }}</time>
                <p>{!! nl2br(e(strip_tags($p->isi))) !!}</p>
            </article>
        @empty
            <x-nq.empty-state ikon="centang">Belum ada pengumuman untuk Anda.</x-nq.empty-state>
        @endforelse
    </section>

    <section class="nq-portal-kartu" id="tiket" aria-labelledby="judul-tiket">
        <h2 id="judul-tiket" class="nq-p-judul">Tiket bantuan</h2>
        <ul class="nq-p-daftar">
            @forelse ($tiket as $t)
                <li class="nq-p-daftar-dua">
                    <div><strong>{{ $t->judul }}</strong><span class="nq-p-redup"><span class="nq-kode">{{ $t->nomor }}</span> · {{ $kategori[$t->kategori] ?? $t->kategori }}</span></div>
                    <x-nq.status :jenis="$jenisTiket[$t->status] ?? 'netral'">{{ ucfirst($t->status) }}</x-nq.status>
                </li>
            @empty
                <li><x-nq.empty-state ikon="kosong">Belum ada tiket.</x-nq.empty-state></li>
            @endforelse
        </ul>
        @can('tiket.ajukan')
            <form method="POST" action="{{ route('portal.tiket') }}" class="nq-p-form">
                @csrf
                <label>Kategori
                    <select name="kategori" required>
                        @foreach ($kategori as $nilai => $label)
                            <option value="{{ $nilai }}" @selected(old('kategori') === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Judul<input name="judul" value="{{ old('judul') }}" required maxlength="191" @error('judul') aria-invalid="true" @enderror></label>
                @error('judul') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <label>Pertanyaan atau kendala<textarea name="isi" rows="4" required maxlength="5000" @error('isi') aria-invalid="true" @enderror>{{ old('isi') }}</textarea></label>
                @error('isi') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <button type="submit" class="nq-p-tombol">Kirim tiket</button>
            </form>
        @endcan
    </section>
@endsection
