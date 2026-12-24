<p>Kasir koperasi & laundry. Satu kotak pindai untuk barcode barang, kartu RFID, QR kartu, dan NIS. Bila NIS dipakai lebih dari satu {{ istilah('santri') }}, pindai QR di kartunya.</p>
<h3>Urutan kerja</h3>
<ol>
    <li><strong>Buka shift</strong> dengan modal awal yang benar-benar ada di laci. Satu outlet hanya punya satu shift terbuka.</li>
    <li>Pindai barang, lalu kartu {{ mb_strtolower(istilah('santri')) }} bila membayar dengan saldo. Cocokkan pas fotonya.</li>
    <li>Bila {{ mb_strtolower(istilah('santri')) }} punya PIN belanja, minta ia mengetik sendiri. Kasir tidak bisa melihat atau mengatur PIN.</li>
    <li>Pegawai membayar dengan <strong>Saldo Pegawai</strong>: pindai kartunya atau ketik NIY, lalu ia mengetik PIN sendiri. PIN pegawai selalu wajib.</li>
    <li><strong>Tutup shift</strong>: hitung uang laci per pecahan dan tentukan setoran.</li>
</ol>
<h3>Aturan</h3>
<ul>
    <li>Pembayaran saldo ditolak bila saldo kurang atau melebihi <strong>batas belanja harian</strong>, yaitu angka terkecil dari batas pondok dan batas {{ mb_strtolower(istilah('wali')) }}.</li>
    <li>PIN salah 5 kali mengunci pembayaran saldo selama 15 menit. Bendahara atau admin unit dapat meresetnya.</li>
    <li>Kartu yang dilaporkan hilang tidak dapat dipakai.</li>
    <li>Transaksi tidak dapat diedit; salah transaksi dibatalkan lewat "Transaksi Koperasi" dengan persetujuan. Saldo dan stok kembali.</li>
    <li>Pembayaran saldo {{ mb_strtolower(istilah('santri')) }} dan saldo pegawai tidak menambah uang laci.</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> saldo Rp60.000, batas harian Rp50.000, belanja 2 roti @Rp5.000 → saldo tersisa Rp50.000 dan sisa batas hari ini Rp40.000.</div>
