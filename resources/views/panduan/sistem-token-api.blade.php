<p>Token API dipakai aplikasi lain (mis. n8n) untuk membaca atau mengirim data lewat REST API. Token selalu atas nama satu akun staf dan <strong>tidak pernah melebihi izin akun itu</strong>; skop mempersempitnya lagi.</p>
<h3>Langkah</h3>
<ol>
    <li>Ketuk <strong>Buat token</strong>, beri nama yang menjelaskan pemakaiannya, lalu pilih pemilik (sebaiknya akun khusus integrasi).</li>
    <li>Centang skop seperlunya saja. Skop bertanda <em>sensitif</em> dicatat di Riwayat Aktivitas setiap kali dipakai.</li>
    <li>Isi masa berlaku (maks. 90 hari) dan, bila server integrasi beralamat tetap, batasi IP-nya.</li>
    <li>Salin token yang muncul — token hanya tampil sekali. Simpan di pengelola rahasia, bukan di chat.</li>
</ol>
<p>Token bocor? Ketuk <strong>Cabut</strong>; integrasi langsung menerima 401. Dalam keadaan darurat pakai <strong>Cabut semua</strong>.</p>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> token "n8n — pengingat WA" milik akun <em>Integrasi</em>, skop <span class="nq-kode">notifikasi:poll</span>, IP <span class="nq-kode">203.0.113.10</span>, berlaku 90 hari.</div>
