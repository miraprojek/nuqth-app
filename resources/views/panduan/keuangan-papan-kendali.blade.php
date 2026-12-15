<p>Papan Kendali menjalankan ±28 pemeriksaan otomatis setiap halaman dibuka (hasil disimpan 1 menit). Setiap lampu selalu disertai ikon dan teks.</p>
<h3>Arti lampu</h3>
<ul>
    <li><strong>✕ Bermasalah (merah)</strong>: angka pembukuan tidak konsisten — mis. jurnal tidak seimbang, saldo kas negatif, piutang buku besar ≠ subledger tagihan. Tangani hari ini.</li>
    <li><strong>! Perlu perhatian (kuning)</strong>: kewajiban rutin belum dikerjakan — opname kas bulan ini, rekonsiliasi bank bulan lalu, bukti transfer menunggu, periode lalu belum ditutup.</li>
    <li><strong>✓ Aman (hijau)</strong>: tidak ada temuan.</li>
</ul>
<h3>Rutinitas bulanan bendahara</h3>
<ol>
    <li>Awal bulan: terbitkan tagihan massal bulan berjalan.</li>
    <li>Harian: terima pembayaran, verifikasi bukti transfer (≤ {{ (int) pengaturan('keuangan.hari_verifikasi_bukti', 2) }} hari), catat kas masuk/keluar.</li>
    <li>Akhir bulan: opname kas fisik, rekonsiliasi bank, lalu ajukan tutup buku.</li>
</ol>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> lampu merah "Piutang buku besar ≠ subledger" biasanya berarti ada jurnal umum yang memakai akun Piutang Santri secara manual. Batalkan jurnal itu lewat menu Jurnal, lalu gunakan diskon/potongan pada tagihan.</div>
