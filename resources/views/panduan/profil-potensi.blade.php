@php($santri = mb_strtolower(istilah('santri')))
@php($wali = mb_strtolower(istilah('wali')))
<p>EQ, SQ, tes penalaran, dan hasil IQ psikolog menyentuh data pribadi {{ $santri }}. Karena itu semuanya terkunci sampai {{ $wali }} menyetujui.</p>
<h3>1. Persetujuan</h3>
<ul>
    <li>{{ istilah('wali') }} menyetujui sendiri di Portal, menu Angket potensi.</li>
    <li>Tanpa HP: minta tanda tangan di formulir kertas, lalu unggah scan-nya lewat <strong>Catat formulir</strong>.</li>
    <li><strong>Cabut</strong> menyembunyikan hasil terkait, mencabut QR-nya, dan mengembalikan profil menjadi draf. Hasil muncul lagi bila izin diberikan kembali.</li>
    <li><strong>Hapus data</strong> menghilangkan data dari aplikasi. Isinya masih bisa dipulihkan pengelola server dari basis data.</li>
</ul>
<h3>2. Hasil psikolog</h3>
<ul>
    <li>Salin angka dan klasifikasi persis seperti laporan psikolog, lalu lampirkan PDF aslinya.</li>
    <li>BK mencocokkan dengan PDF, menulis ringkasan untuk wali kelas, lalu menekan <strong>Verifikasi</strong>. Ringkasan ditolak bila memuat angka IQ.</li>
    <li>Angka hanya bisa dibuka BK, psikolog, dan pimpinan. Setiap pembukaan tercatat di audit.</li>
</ul>
<h3>3. Profil terpadu</h3>
<ul>
    <li><strong>Susun profil</strong> menggabungkan hasil terbaru pada satu tahun ajaran menjadi draf.</li>
    <li>BK membaca narasi dan rekomendasinya, lalu menekan <strong>Setujui profil</strong>. Baru setelah itu profil bisa dicetak dan dibaca wali kelas serta {{ $wali }}.</li>
    <li>Tes penalaran buatan sendiri selalu disebut "Skor Penalaran (bukan IQ)".</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> Ahmad sudah mengisi KM, EQ, dan SQ. BK menyusun profil semester Ganjil, membaca narasinya, menyetujui, lalu mencetak PDF untuk pertemuan dengan {{ $wali }}.</div>
