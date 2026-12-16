<p>Webhook mengirim kabar otomatis ke sistem lain saat sesuatu terjadi: tiket baru, tagihan lunas, pendaftar SPMB diterima, dan lainnya.</p>
<h3>Langkah</h3>
<ol>
    <li>Ketuk <strong>Tambah webhook</strong>, isi URL penerima (wajib <span class="nq-kode">https</span> dan bisa diakses dari internet), lalu pilih event.</li>
    <li>Salin <strong>rahasia</strong> yang muncul dan pasang di penerima untuk memeriksa header <span class="nq-kode">X-Nuqth-Signature</span>.</li>
    <li>Ketuk <strong>Kirim uji</strong>, lalu buka <em>Log Webhook</em> untuk melihat hasilnya.</li>
</ol>
<p>Kiriman gagal dicoba ulang otomatis (1, 5, 30, 120, 360 menit). Setelah itu bisa dikirim ulang manual dari Log Webhook.</p>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> event <span class="nq-kode">pembayaran.lunas</span> ke alur n8n yang mengirim ucapan terima kasih ke wali.</div>
