@php($santri = mb_strtolower(istilah('santri')))
@php($wali = mb_strtolower(istilah('wali')))
<p>Laporan non-akademik per semester: ibadah dan kedisiplinan, tahfidz, akhlak, prestasi, serta talenta. Angkanya diambil sistem; pembina hanya menulis catatan.</p>
<h3>Langkah</h3>
<ol>
    <li>Pilih kelas dan semester. {{ istilah('musyrif') }} hanya melihat {{ $santri }} kamar binaannya.</li>
    <li>Tekan <strong>Isi catatan</strong>. {{ istilah('musyrif') }} mengisi catatan asrama; wali kelas mengisi catatan wali kelas, amanah, dan talenta.</li>
    <li>Buka <strong>Pratinjau</strong> untuk memeriksa PDF draf.</li>
    <li>Wali kelas menekan <strong>Terbitkan</strong>, atau <strong>Terbitkan sekelas</strong>. Isi laporan dibekukan dan {{ $wali }} dapat mengunduhnya di Portal.</li>
</ol>
<h3>Yang perlu diketahui</h3>
<ul>
    <li>Ada yang salah setelah terbit? <strong>Tarik</strong> dengan alasan, perbaiki, lalu terbitkan lagi. QR cetakan lama tidak berlaku.</li>
    <li>Pelanggaran hanya ditulis jumlah dan poinnya. Isi konseling dan kasus BK tidak pernah masuk laporan.</li>
    <li>Bagian potensi muncul bila profilnya sudah disetujui BK. EQ dan SQ juga membutuhkan persetujuan {{ $wali }}; bila dicabut, laporan yang memuatnya kembali menjadi draf.</li>
    <li>Cetak lebih dari 10 laporan berjalan di antrean. Tautan unduhnya muncul di atas daftar.</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> {{ istilah('musyrif') }} menulis "Rajin tahajud dan menjaga kebersihan kamar". Wali kelas menulis catatannya, membuka pratinjau, lalu menekan <strong>Terbitkan sekelas</strong>.</div>
