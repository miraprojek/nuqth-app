@extends('layouts.public')

@section('title', 'Verifikasi Dokumen')

@section('content')
    @php
        $meta = $dok?->metadata_publik_json ?? [];
        $judul = match ($status) {
            'valid' => 'SAH & TERDAFTAR',
            'diganti' => 'DIGANTI VERSI BARU',
            'dicabut' => 'DICABUT',
            default => 'TIDAK DITEMUKAN',
        };
    @endphp
    {{-- Zona Showcase ringan (§15A.8): lencana menggambar diri sekali (CSS). Status selalu ikon + teks. --}}
    <div class="nq-verif mx-auto max-w-xl">
        <p class="text-center text-sm text-ink-muted">Verifikasi dokumen akademik</p>
        <p class="mt-1 break-all text-center nq-kode text-sm text-ink-muted" aria-label="Kode verifikasi">{{ $kode }}</p>

        <div class="nq-verif-kartu nq-verif-{{ $status }} mt-6" role="status">
            <div class="nq-verif-lencana" aria-hidden="true">
                <svg viewBox="0 0 96 96" width="96" height="96">
                    <circle class="nq-verif-cincin" cx="48" cy="48" r="44" />
                    @if ($status === 'valid')
                        <path class="nq-verif-tanda" d="M28 49 l13 13 l27 -29" />
                    @elseif ($status === 'diganti')
                        <path class="nq-verif-tanda" d="M30 40 a19 19 0 0 1 34 -4 M64 28 v9 h-9 M66 56 a19 19 0 0 1 -34 4 M32 68 v-9 h9" />
                    @else
                        <path class="nq-verif-tanda" d="M33 33 L63 63 M63 33 L33 63" />
                    @endif
                </svg>
            </div>

            <h1 class="nq-verif-judul">{{ $judul }}</h1>
            <p class="nq-verif-sub">
                @switch($status)
                    @case('valid') Dokumen ini diterbitkan resmi oleh {{ $meta['lembaga'] ?? $dok?->unit?->nama }} dan tercatat di sistem. @break
                    @case('diganti') Dokumen ini sudah diganti versi yang lebih baru. Gunakan versi terbaru. @break
                    @case('dicabut') Dokumen ini pernah diterbitkan tetapi sudah dicabut{{ $dok?->dicabut_at ? ' pada '.$dok->dicabut_at->translatedFormat('d F Y') : '' }}. Jangan diterima sebagai dokumen resmi. @break
                    @default Kode verifikasi ini tidak terdaftar. Periksa kembali kode pada dokumen atau hubungi lembaga.
                @endswitch
            </p>

            @if ($dok !== null)
                <dl class="nq-verif-data">
                    <div><dt>Jenis dokumen</dt><dd>{{ $dok->jenis_dokumen->getLabel() }}</dd></div>
                    @if ($dok->jalur)<div><dt>Jalur</dt><dd>{{ $dok->jalur->getLabel() }}</dd></div>@endif
                    <div><dt>Lembaga</dt><dd>{{ $meta['lembaga'] ?? $dok->unit?->nama }}</dd></div>
                    @isset($meta['pemilik'])<div><dt>Pemilik</dt><dd>{{ $meta['pemilik'] }}</dd></div>@endisset
                    @isset($meta['nis'])<div><dt>NIS</dt><dd class="nq-kode">{{ $meta['nis'] }}</dd></div>@endisset
                    @isset($meta['kelas'])<div><dt>Kelas</dt><dd>{{ $meta['kelas'] }}</dd></div>@endisset
                    @isset($meta['cakupan'])<div><dt>Cakupan</dt><dd>{{ $meta['cakupan'] }}</dd></div>@endisset
                    <div><dt>Periode</dt><dd>{{ $dok->periode_label }}</dd></div>
                    @if ($dok->nomor_dokumen)<div><dt>Nomor</dt><dd class="nq-kode">{{ $dok->nomor_dokumen }}</dd></div>@endif
                    <div><dt>Sifat data</dt><dd>{{ $dok->final ? 'Final' : 'Data sementara' }}</dd></div>
                    <div><dt>Tanggal terbit</dt><dd class="nq-angka">{{ $dok->diterbitkan_at->translatedFormat('d F Y') }}</dd></div>
                    <div><dt>Sidik dokumen</dt><dd class="nq-kode">{{ substr($dok->payload_hash, 0, 16) }}…</dd></div>
                </dl>

                @if ($pengganti !== null)
                    <a href="{{ $pengganti->url() }}" class="nq-verif-tautan mt-5 inline-flex">Lihat versi terbaru</a>
                @endif
            @endif
        </div>

        <p class="mt-6 text-center text-xs text-ink-muted">Halaman ini tidak menampilkan nilai, NIK, alamat, nomor HP, atau data keuangan — sesuai perlindungan data pribadi.</p>
    </div>
@endsection
