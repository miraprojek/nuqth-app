@extends('layouts.portal')

@section('title', 'Portal')

@section('content')
    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-stone-200">
        <h1 class="text-xl font-semibold">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</h1>
        <p class="mt-2 text-sm text-stone-600">Segera hadir: jadwal, kehadiran, nilai, hafalan, tagihan, dan pengumuman.</p>
    </div>
@endsection
