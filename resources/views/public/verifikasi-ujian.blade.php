@extends('layouts.public')

@section('title', 'Verifikasi Kartu Peserta Ujian')

@section('content')
    @php
        [$judul, $sub] = match ($status) {
            'valid' => ['Kartu berlaku', 'Kartu peserta ini diterbitkan resmi oleh '.pengaturan('pondok.nama').'.'],
            'hubungi' => ['Hubungi panitia', 'Kartu ini terdaftar. Silakan menghubungi panitia ujian sebelum masuk ruang.'],
            'berakhir' => ['Kartu tidak aktif', 'Kartu ini terdaftar, tetapi event ujiannya belum dibuka atau sudah selesai.'],
            default => ['Tidak ditemukan', 'QR ini tidak terdaftar atau sudah diganti dengan kartu baru. Hubungi panitia ujian.'],
        };
    @endphp
    <div class="nq-verif mx-auto max-w-xl">
        <p class="text-center text-sm text-ink-muted">Verifikasi kartu peserta ujian</p>

        <div class="nq-verif-kartu nq-verif-{{ $status === 'valid' ? 'valid' : ($status === 'tidak_ditemukan' ? 'tidak_ditemukan' : 'dicabut') }} mt-6" role="status">
            <div class="nq-verif-lencana" aria-hidden="true">
                <svg viewBox="0 0 96 96" width="96" height="96">
                    <circle class="nq-verif-cincin" cx="48" cy="48" r="44" />
                    <path class="nq-verif-tanda" d="{{ $status === 'valid' ? 'M28 49 l13 13 l27 -29' : ($status === 'tidak_ditemukan' ? 'M33 33 L63 63 M63 33 L33 63' : 'M48 26 L48 54 M48 66 L48 68') }}" />
                </svg>
            </div>
            <h1 class="nq-verif-judul">{{ $judul }}</h1>
            <p class="nq-verif-sub">{{ $sub }}</p>

            @if ($peserta !== null)
                <dl class="nq-verif-data">
                    <div><dt>Event</dt><dd>{{ $peserta->event->nama }}</dd></div>
                    <div><dt>Nomor peserta</dt><dd class="nq-kode">{{ $peserta->no_peserta }}</dd></div>
                    <div><dt>Nama</dt><dd>{{ $nama }}</dd></div>
                </dl>
            @endif
        </div>

        <p class="mt-6 text-center text-xs text-ink-muted">Nama disamarkan sesuai perlindungan data pribadi. Cocokkan nomor peserta dengan kartu fisik.</p>
    </div>
@endsection
