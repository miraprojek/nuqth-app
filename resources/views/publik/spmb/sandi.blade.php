@extends('layouts.publik')

@section('title', 'Atur Sandi Portal')

@section('content')
    <div class="nq-halaman nq-wadah" style="max-width: 560px">
        <header class="nq-halaman-kepala">
            <span class="nq-label-atas">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</span>
            <h1 class="nq-judul-editorial">Atur sandi akun</h1>
        </header>

        @if (! $berlaku)
            <p class="nq-pesan nq-pesan--galat" role="alert">Tautan tidak berlaku, sudah kedaluwarsa, atau sudah dipakai. Minta tautan baru ke panitia/admin pondok.</p>
        @else
            <form method="post" action="{{ route('sandi.atur.kirim', $token) }}" class="nq-kartu-form" novalidate>
                @csrf
                @error('token') <p class="nq-pesan nq-pesan--galat" role="alert">{{ $message }}</p> @enderror
                <div class="nq-medan">
                    <label for="password">Sandi baru</label>
                    <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                    <small>Minimal 8 karakter. Jangan pakai tanggal lahir.</small>
                    @error('password') <p class="nq-galat">{{ $message }}</p> @enderror
                </div>
                <div class="nq-medan">
                    <label for="password_confirmation">Ulangi sandi</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
                </div>
                <button type="submit" class="nq-pil nq-pil--obsidian">Simpan Sandi</button>
            </form>
        @endif
    </div>
@endsection
