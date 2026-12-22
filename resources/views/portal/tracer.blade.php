@extends('layouts.portal-akun')

@section('title', 'Tracer alumni')

@section('isi')
    <section class="nq-portal-kartu" id="riwayat" aria-labelledby="judul-riwayat">
        <h1 id="judul-riwayat" class="nq-p-judul">Riwayat kuliah & kerja</h1>
        <ul class="nq-p-daftar">
            @forelse ($riwayat as $r)
                <li class="nq-p-daftar-dua">
                    <div><strong>{{ $r->instansi }}</strong>
                        <span class="nq-p-redup nq-p-ket">{{ $r->kegiatan->getLabel() }}{{ $r->bidang ? ' · '.$r->bidang : '' }}{{ $r->kota ? ' · '.$r->kota : '' }}</span>
                        <span class="nq-p-redup nq-p-ket nq-angka">{{ $r->mulai->translatedFormat('M Y') }} – {{ $r->selesai?->translatedFormat('M Y') ?? 'sekarang' }}</span></div>
                    <form method="POST" action="{{ route('portal.tracer.arsip', $r->id) }}">@csrf<button type="submit" class="nq-p-tombol nq-p-tombol-kecil nq-p-tombol-garis" aria-label="Arsipkan {{ $r->instansi }}">Arsipkan</button></form>
                </li>
            @empty
                <li><x-nq.empty-state ikon="kosong">Belum ada riwayat. Tambahkan kegiatan Anda setelah lulus.</x-nq.empty-state></li>
            @endforelse
        </ul>
    </section>
    <section class="nq-portal-kartu" aria-labelledby="judul-tambah">
        <h2 id="judul-tambah" class="nq-p-judul">Tambah kegiatan</h2>
        <form method="POST" action="{{ route('portal.tracer.simpan') }}" class="nq-p-form">
            @csrf
            <label>Kegiatan<select name="kegiatan" required>@foreach ($kegiatan as $k)<option value="{{ $k->value }}" @selected(old('kegiatan') === $k->value)>{{ $k->getLabel() }}</option>@endforeach</select></label>
            @foreach ([['instansi', 'Kampus, instansi, atau usaha', 'text', true], ['bidang', 'Jurusan atau jabatan (opsional)', 'text', false], ['kota', 'Kota (opsional)', 'text', false], ['mulai', 'Mulai', 'date', true], ['selesai', 'Selesai (kosongkan bila masih berjalan)', 'date', false]] as [$n, $l, $t, $w])
                <label>{{ $l }}<input type="{{ $t }}" name="{{ $n }}" value="{{ old($n) }}" maxlength="150" @required($w) @error($n) aria-invalid="true" @enderror></label>
                @error($n) <span class="nq-p-galat">{{ $message }}</span> @enderror
            @endforeach
            <button type="submit" class="nq-p-tombol">Simpan</button>
        </form>
    </section>
@endsection
