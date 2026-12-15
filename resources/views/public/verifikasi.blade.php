@extends('layouts.public')

@section('title', $surat !== null ? 'Verifikasi Surat' : 'Verifikasi SKL')

@section('content')
    {{-- Zona Showcase ringan (§15A.8): lencana menggambar diri sekali (CSS), tanpa pustaka gerak. --}}
    <div class="nq-verif mx-auto max-w-xl">
        <p class="text-center text-sm text-ink-muted">{{ $surat !== null ? 'Verifikasi surat resmi' : 'Verifikasi dokumen kelulusan' }}</p>
        <p class="mt-1 text-center nq-kode text-sm text-ink-muted" aria-label="Kode verifikasi">{{ $kode }}</p>

        <div class="nq-verif-kartu nq-verif-{{ $status }} mt-6" role="status">
            <div class="nq-verif-lencana" aria-hidden="true">
                <svg viewBox="0 0 96 96" width="96" height="96">
                    <circle class="nq-verif-cincin" cx="48" cy="48" r="44" />
                    @if ($status === 'valid')
                        <path class="nq-verif-tanda" d="M28 49 l13 13 l27 -29" />
                    @else
                        <path class="nq-verif-tanda" d="M33 33 L63 63 M63 33 L33 63" />
                    @endif
                </svg>
            </div>

            @if ($surat !== null && $status === 'valid')
                <h1 class="nq-verif-judul">Surat sah</h1>
                <p class="nq-verif-sub">Surat ini diterbitkan resmi oleh {{ pengaturan('pondok.nama') }}.</p>
            @elseif ($surat !== null)
                <h1 class="nq-verif-judul">Surat dibatalkan</h1>
                <p class="nq-verif-sub">Surat ini pernah diterbitkan tetapi sudah dibatalkan. Jangan diterima sebagai surat resmi.</p>
            @elseif ($status === 'valid')
                <h1 class="nq-verif-judul">Dokumen sah</h1>
                <p class="nq-verif-sub">SKL ini diterbitkan resmi oleh {{ pengaturan('pondok.nama') }} dan masih berlaku.</p>
            @elseif ($status === 'dicabut')
                <h1 class="nq-verif-judul">Dokumen dicabut</h1>
                <p class="nq-verif-sub">SKL ini pernah diterbitkan tetapi sudah dicabut{{ $skl?->dicabut_pada ? ' pada '.$skl->dicabut_pada->translatedFormat('d F Y') : '' }}. Jangan diterima sebagai bukti kelulusan.</p>
            @else
                <h1 class="nq-verif-judul">Tidak ditemukan</h1>
                <p class="nq-verif-sub">Kode verifikasi ini tidak terdaftar. Periksa kembali kode pada dokumen atau hubungi pondok.</p>
            @endif

            @if ($surat !== null)
                <dl class="nq-verif-data">
                    <div><dt>Nomor</dt><dd class="nq-kode">{{ $surat->nomor }}</dd></div>
                    <div><dt>Tanggal</dt><dd class="nq-angka">{{ $surat->tanggal->translatedFormat('d F Y') }}</dd></div>
                    <div><dt>Perihal</dt><dd>{{ $surat->perihal }}</dd></div>
                    @if ($surat->penandatangan_nama)<div><dt>Penanda tangan</dt><dd>{{ $surat->penandatangan_nama }}</dd></div>@endif
                </dl>
            @endif

            @if ($skl !== null)
                <dl class="nq-verif-data">
                    <div><dt>Nama</dt><dd>{{ $skl->data['santri']['nama'] ?? '—' }}</dd></div>
                    <div><dt>NIS</dt><dd class="nq-kode">{{ $nisSamar }}</dd></div>
                    <div><dt>Satuan pendidikan</dt><dd>{{ $skl->data['unit']['nama'] ?? $skl->unit?->nama }}</dd></div>
                    <div><dt>Nomor</dt><dd class="nq-kode">{{ $skl->nomor }}</dd></div>
                    <div><dt>Tanggal lulus</dt><dd class="nq-angka">{{ $skl->tanggal_lulus?->translatedFormat('d F Y') }}</dd></div>
                    @if ($status === 'valid' && $skl->rata_rata !== null)
                        <div><dt>Rata-rata nilai</dt><dd class="nq-angka">{{ number_format((float) $skl->rata_rata, 2, ',', '.') }}</dd></div>
                    @endif
                </dl>
            @endif
        </div>

        <p class="mt-6 text-center text-xs text-ink-muted">Halaman ini hanya menampilkan data minimum sesuai perlindungan data pribadi.</p>
    </div>
@endsection
