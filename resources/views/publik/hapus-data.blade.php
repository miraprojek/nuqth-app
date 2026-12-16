@extends('layouts.publik')

@section('title', 'Permintaan Hapus Data')

@section('content')
    <div class="nq-halaman nq-wadah" style="max-width: 760px">
        <header class="nq-halaman-kepala">
            <span class="nq-label-atas">Privasi</span>
            <h1 class="nq-judul-editorial">Permintaan Hapus Data</h1>
            <p>Petugas privasi pondok akan menghubungi Anda melalui kontak yang Anda isi untuk verifikasi sebelum data diproses.</p>
        </header>

        @if (session('nomor'))
            <p class="nq-pesan nq-pesan--ok" role="status">Permintaan diterima dengan nomor <strong class="nq-nomor">{{ session('nomor') }}</strong>. Simpan nomor ini untuk menanyakan perkembangan.</p>
        @endif

        <form method="post" action="{{ route('publik.hapus-data.kirim') }}" class="nq-kartu-form" novalidate>
            @csrf
            <div class="nq-medan-baris">
                <div class="nq-medan">
                    <label for="nama">Nama lengkap</label>
                    <input id="nama" name="nama" value="{{ old('nama') }}" required maxlength="120" autocomplete="name" @error('nama') aria-invalid="true" @enderror>
                    @error('nama') <p class="nq-galat">{{ $message }}</p> @enderror
                </div>
                <div class="nq-medan">
                    <label for="kontak">Nomor WhatsApp atau email</label>
                    <input id="kontak" name="kontak" value="{{ old('kontak') }}" required maxlength="120" autocomplete="email" @error('kontak') aria-invalid="true" @enderror>
                    @error('kontak') <p class="nq-galat">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="nq-medan">
                <label for="hubungan">Hubungan dengan data</label>
                <select id="hubungan" name="hubungan" required>
                    @foreach ($hubungan as $nilai => $label)
                        <option value="{{ $nilai }}" @selected(old('hubungan') === $nilai)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('hubungan') <p class="nq-galat">{{ $message }}</p> @enderror
            </div>
            <div class="nq-medan">
                <label for="alasan">Data apa yang ingin dihapus dan alasannya</label>
                <textarea id="alasan" name="alasan" required minlength="10" maxlength="2000" @error('alasan') aria-invalid="true" @enderror>{{ old('alasan') }}</textarea>
                @error('alasan') <p class="nq-galat">{{ $message }}</p> @enderror
            </div>
            <x-nq.captcha formulir="hapus-data" />
            <button type="submit" class="nq-pil nq-pil--obsidian">Kirim Permintaan <x-nq.ikon nama="kirim" /></button>
        </form>
    </div>
@endsection
