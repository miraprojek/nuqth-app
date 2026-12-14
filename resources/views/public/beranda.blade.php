@extends('layouts.public')

@section('title', pengaturan('pondok.nama'))

@section('content')
    <section class="rounded-xl bg-surface p-8 border border-garis">
        <h1 class="text-3xl font-bold text-ink">{{ pengaturan('pondok.nama') }}</h1>
        @if (filled(pengaturan('pondok.tagline')))
            <p class="mt-2 text-lg text-ink-muted">{{ pengaturan('pondok.tagline') }}</p>
        @endif
        <p class="mt-6 text-ink-muted">
            Sistem informasi pondok untuk {{ istilah('santri') }}, {{ istilah('ustadz') }}, dan {{ istilah('wali') }}.
            Beranda lengkap (SPMB, berita, agenda) hadir di tahap berikutnya.
        </p>
        <div class="mt-8 flex flex-wrap gap-3">
            <a href="{{ url('/admin') }}" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 font-medium text-white hover:bg-primary-hover">Masuk</a>
            <a href="{{ route('portal') }}" class="inline-flex min-h-11 items-center rounded-lg px-5 font-medium text-primary ring-1 ring-primary hover:bg-primary-soft">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</a>
        </div>
    </section>
@endsection
