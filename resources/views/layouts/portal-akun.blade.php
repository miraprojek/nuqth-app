{{-- Halaman portal untuk pengguna masuk: kepala berisi sapaan, pemilih anak (wali > 1 anak), dan kapsul nav. --}}
@extends('layouts.portal')

@section('kepala-aksi')
    <a href="{{ route('portal.profil') }}" class="nq-p-avatar" aria-label="Profil & keluar">
        {{ mb_strtoupper(mb_substr($konteks->user->name, 0, 1)) }}
    </a>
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
    @if ($santri !== null)
        <div class="nq-p-identitas">
            <strong>{{ $santri->nama }}</strong>
            <span>{{ $santri->kelas?->nama ?? 'Belum ada kelas' }} · NIS <span class="nq-angka">{{ $santri->nis }}</span></span>
        </div>
    @endif
@endsection

@section('content')
    @if ($santri === null)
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
