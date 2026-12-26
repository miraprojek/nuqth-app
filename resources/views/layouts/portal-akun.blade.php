{{-- Halaman portal untuk pengguna masuk: kepala berisi sapaan, pemilih anak (wali > 1 anak), dan kapsul nav. --}}
@extends('layouts.portal')

@section('kepala-aksi')
    <span class="nq-p-kepala-aksi">
    <button type="button" class="nq-p-bantuan" data-nq-bantuan-buka data-nq-tur="portal-bantuan" aria-haspopup="dialog" aria-label="Bantuan, Pemandu & Tur">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.4-2.7 4"/><path d="M12 17.3h.01"/></svg>
        <span>Bantuan</span>
    </button>
    <a href="{{ route('portal.profil') }}" class="nq-p-avatar" aria-label="Profil & keluar">
        {{ mb_strtoupper(mb_substr($konteks->user->name, 0, 1)) }}
    </a>
    </span>
@endsection

@section('sapaan')
    Assalamu‘alaikum, {{ \Illuminate\Support\Str::of($konteks->user->name)->explode(' ')->first() }}
@endsection

@section('kepala-bawah')
    @if ($anak->count() > 1)
        <nav class="nq-p-anak" aria-label="Pilih {{ mb_strtolower(istilah('santri')) }}">
            @foreach ($anak as $a)
                <a href="{{ url()->current() }}?anak={{ $a->id }}" @class(['nq-aktif' => $santri?->id === $a->id]) @if ($santri?->id === $a->id) aria-current="true" @endif>
                    {{ \Illuminate\Support\Str::of($a->nama)->explode(' ')->take(2)->implode(' ') }}
                </a>
            @endforeach
        </nav>
    @endif
    @if ($konteks->isAlumni() && ($al = $konteks->alumni()))
        <div class="nq-p-identitas">
            <strong>{{ $al->nama }}</strong>
            <span>Alumni {{ $al->angkatan_ke ? 'Angkatan ke-'.$al->angkatan_ke.' · ' : '' }}Lulus <span class="nq-angka">{{ $al->angkatan }}</span></span>
        </div>
    @elseif ($santri !== null)
        <div class="nq-p-identitas">
            <strong>{{ $santri->nama }}</strong>
            <span>{{ $santri->kelas?->nama ?? 'Belum ada kelas' }} · NIS <span class="nq-angka">{{ $santri->nis }}</span></span>
        </div>
    @endif
@endsection

@section('content')
    @if ($belumTerhubung ?? ($santri === null && $konteks->alumni() === null))
        <section class="nq-portal-kartu">
            <x-nq.empty-state judul="Akun belum terhubung ke {{ mb_strtolower(istilah('santri')) }}">
                Hubungi admin pondok agar akun Anda dihubungkan ke data {{ mb_strtolower(istilah('santri')) }}.
            </x-nq.empty-state>
        </section>
    @else
        @yield('isi')
    @endif
@endsection

@section('navbawah')
    <x-nq.portal-navbawah :item="$menu" />
@endsection

@section('lembar')
    @include('portal.bantuan')
    {!! \App\Support\Tur\RegistriTur::skrip($konteks->user, 'portal') !!}
@endsection
