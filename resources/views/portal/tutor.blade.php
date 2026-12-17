@extends('layouts.portal-akun')

@section('title', 'AI Tutor')

@section('isi')
    <section class="nq-portal-kartu nq-p-lebar nq-p-tutor" aria-labelledby="judul-tutor">
        <span class="nq-p-tutor-ikon" aria-hidden="true">{!! \App\Filament\Support\IkonGaris::svg('ai') !!}</span>
        <h1 id="judul-tutor" class="nq-p-judul">AI Tutor</h1>
        <p>Teman belajar yang menjelaskan materi, menguji hafalan, dan memberi latihan soal — dengan pengawasan ustadz.</p>
        <x-nq.status jenis="info">Segera hadir</x-nq.status>
        <p class="nq-p-redup">Fitur ini dibuka bertahap setelah uji coba bersama asatidz. Sementara itu, gunakan jadwal, tugas, dan peta hafalan.</p>
    </section>
@endsection
