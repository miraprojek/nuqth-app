@extends('layouts.portal-akun')

@section('title', 'Profil')

@section('isi')
    <section class="nq-portal-kartu" aria-labelledby="judul-profil">
        <h1 id="judul-profil" class="nq-p-judul">Profil</h1>
        <dl class="nq-p-profil">
            <div><dt>Nama</dt><dd>{{ $konteks->user->name }}</dd></div>
            <div><dt>Peran</dt><dd>{{ match ($konteks->peran()) { 'wali' => istilah('wali'), 'alumni' => 'Alumni', default => istilah('santri') } }}</dd></div>
            <div><dt>Email</dt><dd>{{ $konteks->user->email }}</dd></div>
            <div><dt>Nomor HP</dt><dd class="nq-angka">{{ \App\Support\Masker::phone($konteks->user->phone) ?? '—' }}</dd></div>
        </dl>
    </section>

    @if ($santriDilihat && ! $konteks->isAlumni())
        <section class="nq-portal-kartu" aria-labelledby="judul-rombel">
            <h2 id="judul-rombel" class="nq-p-judul">Rombel {{ $santriDilihat->nama }}</h2>
            <x-nq.identitas-rombel :rombel="$rombel" style="margin-top:.75rem" />
        </section>
    @endif

    @can('portal.profil')
        <section class="nq-portal-kartu" aria-labelledby="judul-ubah">
            <h2 id="judul-ubah" class="nq-p-judul">Ubah kontak & sandi</h2>
            <form method="POST" action="{{ route('portal.profil.simpan') }}" class="nq-p-form" autocomplete="off">
                @csrf
                <label>Email baru (opsional)<input type="email" name="email" value="{{ old('email') }}" maxlength="150" autocomplete="email" @error('email') aria-invalid="true" @enderror></label>
                @error('email') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <label>Nomor HP baru (opsional)<input type="tel" name="phone" value="{{ old('phone') }}" inputmode="tel" autocomplete="tel" @error('phone') aria-invalid="true" @enderror></label>
                @error('phone') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <label>Sandi baru (opsional)<input type="password" name="password" autocomplete="new-password" @error('password') aria-invalid="true" @enderror></label>
                @error('password') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <label>Ulangi sandi baru<input type="password" name="password_confirmation" autocomplete="new-password"></label>
                <label>Sandi saat ini<input type="password" name="sandi_lama" required autocomplete="current-password" @error('sandi_lama') aria-invalid="true" @enderror></label>
                @error('sandi_lama') <span class="nq-p-galat">{{ $message }}</span> @enderror
                <button type="submit" class="nq-p-tombol">Simpan</button>
            </form>
        </section>
    @endcan

    @include('akun.keamanan', ['user' => $konteks->user])

    @if ($kunciTur = \App\Support\Tur\RegistriTur::utama($konteks->user, 'portal'))
        <section class="nq-portal-kartu" aria-labelledby="judul-bantuan-profil">
            <h2 id="judul-bantuan-profil" class="nq-p-judul">Bantuan</h2>
            <p class="nq-p-redup">Ulangi pengenalan portal, atau tanya Pemandu dari tombol Bantuan di atas.</p>
            <button type="button" class="nq-tur-mulai" data-nq-tur-mulai="{{ $kunciTur }}">Mulai Tur Interaktif</button>
        </section>
    @endif

    <section class="nq-portal-kartu">
        <form method="POST" action="{{ route('portal.keluar') }}">
            @csrf
            <button type="submit" class="nq-p-tombol nq-p-tombol-garis">{!! \App\Filament\Support\IkonGaris::svg('keluar') !!} Keluar</button>
        </form>
    </section>
@endsection
