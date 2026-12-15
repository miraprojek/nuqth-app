<p>Antrean bukti transfer yang harus dicocokkan dengan mutasi rekening sebelum menjadi pembayaran.</p>
<ol>
    <li>Buka mutasi rekening (internet banking/rekening koran).</li>
    <li>Cocokkan nominal: dua digit terakhir = kode unik {{ mb_strtolower(istilah('santri')) }}; sistem menandai "Kode unik cocok".</li>
    <li><strong>Verifikasi</strong> bila dana benar-benar masuk → pembayaran, alokasi tagihan, dan jurnal dibuat otomatis.</li>
    <li><strong>Tolak</strong> dengan alasan bila dana tidak ditemukan.</li>
</ol>
<p>Bukti yang menunggu lebih dari {{ (int) pengaturan('keuangan.hari_verifikasi_bukti', 2) }} hari menyalakan lampu kuning di Papan Kendali.</p>
