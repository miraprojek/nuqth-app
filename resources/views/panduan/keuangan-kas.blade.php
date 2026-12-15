<p>Pembukuan kas harian: kas masuk, kas keluar, dan setor/tarik bank (mutasi antar kas/bank). Setiap transaksi langsung dijurnal.</p>
<h3>Aturan</h3>
<ul>
    <li>Transaksi ≥ {{ \App\Accounting\Rupiah::format(\App\Accounting\AntreanPersetujuan::ambang()) }} masuk <strong>antrean persetujuan</strong> dan baru diposting setelah disetujui pimpinan (bukan pencatatnya sendiri).</li>
    <li>Transaksi terposting tidak dapat diedit — gunakan <strong>Batalkan</strong> (jurnal pembalik bersetujuan).</li>
    <li>Periode yang sudah ditutup tidak menerima transaksi bertanggal di dalamnya.</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> setor tunai Rp8.000.000 ke bank = "Setor/tarik bank (mutasi)", dari Kas Tunai ke Bank Utama. Karena ≥ ambang, transaksi menunggu persetujuan sebelum saldo berpindah.</div>
