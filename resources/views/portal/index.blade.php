@extends('layouts.portal')

@section('title', 'Portal')

@section('content')
    <div class="rounded-xl bg-surface p-6 border border-garis">
        <h1 class="text-xl font-semibold">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</h1>
        <p class="mt-2 text-sm text-ink-muted">Segera hadir: jadwal, kehadiran, nilai, hafalan, tagihan, dan pengumuman.</p>
    </div>
@endsection
