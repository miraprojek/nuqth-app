@extends('layouts.public')

@section('title', 'Cek Laporan')

@section('content')
    <div class="mx-auto max-w-xl">
        <h1 class="text-2xl font-bold text-ink">Tanggapan laporan</h1>
        <p class="mt-1 font-mono text-sm text-ink-muted">{{ $kode }}</p>
        @if ($laporan === null)
            <div class="mt-6 rounded-xl border border-garis bg-white p-5" role="status">✗ Kode lacak tidak ditemukan. Periksa kembali penulisan kodenya.</div>
        @else
            <div class="mt-6 rounded-xl border border-garis bg-white p-5" role="status">
                <p class="text-sm text-ink-muted">Status</p>
                <p class="text-lg font-semibold">{{ $laporan->status->getLabel() }}</p>
                <p class="mt-4 text-sm text-ink-muted">Tanggapan pondok</p>
                <p class="mt-1 whitespace-pre-line">{{ $laporan->tanggapan ?: 'Laporanmu sedang ditelaah. Silakan cek kembali nanti.' }}</p>
            </div>
        @endif
        <a href="{{ route('bsan.lapor') }}" class="mt-6 inline-flex min-h-11 items-center text-primary">← Kembali ke Lapor Aman</a>
    </div>
@endsection
