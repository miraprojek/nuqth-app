<p>Tagihan adalah piutang {{ mb_strtolower(istilah('santri')) }}. Setiap tagihan otomatis dijurnal (Piutang di debit, Pendapatan di kredit) dan tidak dapat diedit setelah terbit.</p>
<h3>Alur</h3>
<ol>
    <li>Siapkan <strong>Jenis Tagihan</strong> (SPP/syahriah, makan, asrama, …) beserta nominal dan akun pendapatannya.</li>
    <li><strong>Terbitkan tagihan massal</strong>: pilih unit, jenis, dan periode. Langkah kedua menampilkan <em>ringkasan dampak</em> (jumlah {{ mb_strtolower(istilah('santri')) }}, total piutang, jurnal) sebelum Anda menekan Terbitkan.</li>
    <li>Beri <strong>diskon/beasiswa/subsidi</strong> per tagihan; potongan langsung dijurnal.</li>
    <li>Atur <strong>cicilan</strong> bila {{ mb_strtolower(istilah('wali')) }} membayar bertahap; umur piutang dihitung per cicilan.</li>
    <li>Salah terbit? <strong>Batalkan tagihan</strong> (hanya bila belum ada pembayaran); pembatalan menunggu persetujuan pejabat lain.</li>
</ol>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> SPP Rp500.000 × 120 {{ mb_strtolower(istilah('santri')) }} periode 2026-12 → 120 tagihan bernomor INV-202612-…, satu jurnal Rp60.000.000. Menerbitkan ulang periode yang sama melewati {{ mb_strtolower(istilah('santri')) }} yang sudah punya tagihan.</div>
