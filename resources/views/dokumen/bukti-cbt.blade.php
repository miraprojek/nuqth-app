{{-- Bukti selesai CBT untuk peserta (docs/STANDAR-PDF.md). Nilai hanya ikut bila sudah dipublikasikan. --}}
@extends('dokumen._layout-dokumen')
@php
    $jam = fn ($t): string => $t?->translatedFormat('l, j F Y H.i') ?? '–';
    $baris = array_filter([
        ['Nama', $p->santri->nama],
        [$p->pesertaEvent ? 'No. peserta' : 'NIS', $p->pesertaEvent->no_peserta ?? $p->santri->nis],
        ['Kelas · ruang', $p->kelas->nama.' · '.($p->ruang->nama ?? '–')],
        ['Ujian', $ujian->judul],
        ['Mata pelajaran', $ujian->mapel->nama],
        ['Mulai', $jam($p->mulai_pada)],
        ['Dikumpulkan', $jam($p->selesai_pada)],
        ['Terjawab', $p->jumlah_terjawab.' dari '.count($p->urutan_soal_json ?? []).' soal'],
        ['Status', $p->status->getLabel()],
        $ujian->tampilkan_nilai && $p->nilai !== null ? ['Nilai', \App\Support\Cbt\SkorCbt::tampil($p->nilai)] : null,
    ]);
@endphp
@section('judul-berkas', 'Bukti Selesai Ujian')
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">BUKTI SELESAI UJIAN</div>
    <div class="subjudul">{{ $ujian->event->nama ?? $ujian->judul }}</div>
    <table class="daftar">
        @foreach ($baris as [$label, $nilai])<tr><td class="l">{{ $label }}</td><td class="t">:</td><td>@if (in_array($label, ['Nama', 'Nilai'], true))<strong>{{ $nilai }}</strong>@else{{ $nilai }}@endif</td></tr>@endforeach
    </table>
    <p class="kecil">Dicetak {{ now()->translatedFormat('j F Y H.i') }}. Bukti ini hanya menyatakan jawaban sudah diterima; nilai resmi mengikuti rapor.</p>
@endsection
