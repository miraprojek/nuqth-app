<p>Pembayaran tunai di loket atau transfer manual. Uang dialokasikan otomatis ke tagihan dengan jatuh tempo paling awal; lebih bayar ditolak.</p>
<h3>Kode unik transfer</h3>
<p>Setiap {{ mb_strtolower(istilah('santri')) }} punya <strong>kode unik 2 digit</strong>. {{ istilah('wali') }} mentransfer jumlah tagihan + kode unik, sehingga mutasi rekening langsung dikenali. Kode unik dicatat sebagai pendapatan lain-lain.</p>
<h3>Alur</h3>
<ol>
    <li><strong>Terima pembayaran</strong>: pilih {{ mb_strtolower(istilah('santri')) }} — tagihan terbuka tampil — isi jumlah dan metode.</li>
    <li>Cetak <strong>kwitansi PDF</strong> dari notifikasi atau tombol Kwitansi.</li>
    <li>Salah catat? <strong>Batalkan</strong>: jurnal pembalik dibuat setelah disetujui pejabat lain; tagihan kembali terbuka.</li>
</ol>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> tagihan SPP Rp500.000, kode unik 37 → {{ mb_strtolower(istilah('wali')) }} mentransfer Rp500.037. Di Verifikasi Transfer sistem menandai "Kode unik cocok"; pembayaran tagihan Rp500.000 + pendapatan lain Rp37.</div>
