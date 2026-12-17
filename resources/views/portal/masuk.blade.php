@extends('layouts.portal')

@section('title', 'Masuk')

@section('sapaan', 'Assalamu‘alaikum. Masuk untuk melihat kehadiran, hafalan, nilai, dan tagihan.')

@section('content')
    <section class="nq-portal-kartu" aria-labelledby="judul-masuk">
        <h1 id="judul-masuk">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</h1>
        <p>Gunakan email atau nomor HP yang terdaftar di pondok.</p>
        <form method="POST" action="{{ route('portal.masuk.kirim') }}" class="nq-p-form">
            @csrf
            <label>Email atau nomor HP
                <input name="identitas" value="{{ old('identitas') }}" required autocomplete="username" autocapitalize="none" spellcheck="false" @error('identitas') aria-invalid="true" aria-describedby="galat-identitas" @enderror>
            </label>
            @error('identitas') <span class="nq-p-galat" id="galat-identitas">{{ $message }}</span> @enderror
            <label>Sandi
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            @error('password') <span class="nq-p-galat">{{ $message }}</span> @enderror
            <label class="nq-p-centang"><input type="checkbox" name="ingat" value="1"> Ingat saya di perangkat ini</label>
            <button type="submit" class="nq-p-tombol">{!! \App\Filament\Support\IkonGaris::svg('masuk') !!} Masuk</button>
        </form>
        <p class="nq-p-redup">Belum punya sandi? Akun dibuat saat daftar ulang; tautan atur sandi dikirim lewat WhatsApp. Lupa sandi? Hubungi admin pondok.</p>
    </section>
    <p class="nq-p-catatan-kaki"><a href="{{ url('/') }}">Kembali ke beranda pondok</a> · <a href="{{ url('/admin') }}">Masuk staf</a></p>
@endsection
