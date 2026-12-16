@extends('layouts.publik')

@section('title', 'Kebijakan Privasi')

@section('content')
    <div class="nq-halaman nq-wadah">
        <header class="nq-halaman-kepala">
            <span class="nq-label-atas">UU No. 27/2022 Pelindungan Data Pribadi</span>
            <h1 class="nq-judul-editorial">Kebijakan Privasi</h1>
            <p>Bagaimana {{ pengaturan('pondok.nama') }} mengumpulkan, memakai, dan melindungi data pribadi {{ mb_strtolower(istilah('santri')) }}, {{ mb_strtolower(istilah('wali')) }}, dan pendaftar.</p>
        </header>
        <div class="nq-prosa">
            <h2>Data yang kami kumpulkan</h2>
            <p>Identitas calon {{ mb_strtolower(istilah('santri')) }} dan {{ mb_strtolower(istilah('wali')) }} saat pendaftaran (nama, tanggal lahir, alamat, nomor telepon, NIK, berkas pendukung), data akademik, kehadiran, pembinaan, dan keuangan selama menjadi {{ mb_strtolower(istilah('santri')) }}.</p>
            <h2>Tujuan penggunaan</h2>
            <ul>
                <li>Seleksi penerimaan, administrasi pendidikan, dan pelaporan resmi.</li>
                <li>Komunikasi dengan {{ mb_strtolower(istilah('wali')) }}: tagihan, kehadiran, perkembangan belajar, dan pengumuman.</li>
                <li>Keamanan dan keselamatan {{ mb_strtolower(istilah('santri')) }} di lingkungan pondok.</li>
            </ul>
            <h2>Perlindungan</h2>
            <p>NIK disimpan terenkripsi dan hanya ditampilkan sebagian. Berkas pendaftaran disimpan di penyimpanan privat dan hanya dapat dibuka panitia melalui tautan sementara. Akses petugas dibatasi sesuai peran dan setiap perubahan tercatat di log audit.</p>
            <h2>Foto di situs publik</h2>
            <p>Foto di beranda dan galeri dipilih admin pondok. Bila Anda keberatan foto putra-putri Anda tampil, ajukan permintaan penghapusan.</p>
            <h2>Hak Anda</h2>
            <p>Anda berhak meminta salinan, perbaikan, atau penghapusan data pribadi sesuai ketentuan. Data akademik dan keuangan yang wajib disimpan menurut peraturan tidak dihapus permanen, tetapi dapat dibatasi penggunaannya.</p>
            <p><a href="{{ route('publik.hapus-data') }}" class="nq-pil nq-pil--zamrud">Ajukan Permintaan Hapus Data</a></p>
        </div>
    </div>
@endsection
