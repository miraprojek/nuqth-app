@extends('layouts.publik')

@section('title', 'Bukti Pendaftaran '.$p->nomor)
@section('nav-aktif', 'spmb')

@section('content')
    <div class="nq-halaman nq-wadah nq-spmb" style="max-width: 760px">
        <p class="nq-pesan nq-pesan--ok" role="status">Pendaftaran berhasil dikirim. Simpan nomor ini — bersama tanggal lahir, nomor ini dipakai untuk cek status.</p>

        <article class="nq-bukti" aria-labelledby="judul-bukti">
            <header class="nq-bukti-kepala" data-nq-gelap>
                <span class="nq-label-atas">Bukti pendaftaran SPMB</span>
                <h1 id="judul-bukti" class="nq-nomor nq-bukti-nomor">{{ $p->nomor }}</h1>
                <p>{{ pengaturan('pondok.nama') }} · {{ $p->gelombang->unit->nama }}</p>
            </header>
            <dl class="nq-bukti-rinci">
                <div><dt>Nama calon {{ mb_strtolower(istilah('santri')) }}</dt><dd>{{ $p->nama }}</dd></div>
                <div><dt>Tanggal lahir</dt><dd>{{ $p->tanggal_lahir->translatedFormat('j F Y') }}</dd></div>
                <div><dt>Gelombang</dt><dd>{{ $p->gelombang->nama }}</dd></div>
                <div><dt>Jalur</dt><dd>{{ $p->jalur->nama }}</dd></div>
                <div><dt>Tipe asrama</dt><dd>{{ \App\Models\SpmbPendaftar::TIPE_ASRAMA[$p->tipe_asrama] ?? $p->tipe_asrama }}</dd></div>
                <div><dt>{{ istilah('wali') }}</dt><dd>{{ $p->wali_nama }} · <span class="nq-angka">{{ \App\Support\Masker::phone($p->wali_phone) }}</span></dd></div>
                <div><dt>Berkas terunggah</dt><dd class="nq-angka">{{ $p->dokumen->count() }}</dd></div>
                <div><dt>Status</dt><dd><x-nq.status :jenis="$p->status->lencana()">{{ $p->status->getLabel() }}</x-nq.status></dd></div>
                @if ($p->gelombang->pengumuman_pada)
                    <div><dt>Pengumuman</dt><dd>{{ $p->gelombang->pengumuman_pada->translatedFormat('l, j F Y') }}</dd></div>
                @endif
            </dl>
        </article>

        <div class="nq-langkah-aksi">
            <a href="{{ URL::temporarySignedRoute('spmb.bukti.pdf', now()->addDays(60), ['nomor' => $p->nomor]) }}" class="nq-pil nq-pil--obsidian" target="_blank">
                <x-nq.ikon nama="unduh" /> Unduh / cetak PDF</a>
            <a href="{{ route('spmb.status') }}" class="nq-pil nq-pil--garis">Cek Status</a>
        </div>
    </div>
@endsection
