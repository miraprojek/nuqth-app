@extends('layouts.portal')

@section('title', 'Portal')

@section('sapaan', 'Assalamu‘alaikum — portal sedang disiapkan.')

@section('content')
    <section class="nq-portal-kartu">
        <h1>Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</h1>
        <p>Segera hadir: jadwal, kehadiran, nilai, hafalan, tagihan, dan pengumuman.</p>
    </section>
@endsection

{{-- Fase 10: @section('navbawah') <x-nq.portal-navbawah :item="$menuPortal" /> @endsection --}}
