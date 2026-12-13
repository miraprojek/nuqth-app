@extends('layouts.public')

@section('title', pengaturan('pondok.nama'))

@section('content')
    <section class="rounded-2xl bg-white p-8 shadow-sm ring-1 ring-stone-200">
        <h1 class="text-3xl font-bold text-emerald-900">{{ pengaturan('pondok.nama') }}</h1>
        @if (filled(pengaturan('pondok.tagline')))
            <p class="mt-2 text-lg text-stone-600">{{ pengaturan('pondok.tagline') }}</p>
        @endif
        <p class="mt-6 text-stone-600">
            Sistem informasi pondok untuk {{ istilah('santri') }}, {{ istilah('ustadz') }}, dan {{ istilah('wali') }}.
            Beranda lengkap (SPMB, berita, agenda) hadir di tahap berikutnya.
        </p>
        <div class="mt-8 flex flex-wrap gap-3">
            <a href="{{ url('/admin') }}" class="inline-flex min-h-11 items-center rounded-lg bg-emerald-700 px-5 font-medium text-white hover:bg-emerald-800">Masuk</a>
            <a href="{{ route('portal') }}" class="inline-flex min-h-11 items-center rounded-lg px-5 font-medium text-emerald-800 ring-1 ring-emerald-700 hover:bg-emerald-50">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</a>
        </div>
    </section>
@endsection
