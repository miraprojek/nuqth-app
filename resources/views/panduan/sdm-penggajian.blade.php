<p>Penggajian bulanan dihitung otomatis dari komponen gaji tiap pegawai, kehadiran, dan jam mengajar yang tercatat di jurnal mengajar.</p>
<h3>Alur</h3>
<ol>
    <li><strong>Hitung gaji</strong> untuk satu bulan dan unit. Hasilnya draf dan boleh dihitung ulang sampai benar.</li>
    <li><strong>Posting</strong>: jurnal beban gaji dibuat, slip terkunci, bukti potong PPh 21 terbit. Total ≥ {{ \App\Accounting\Rupiah::format(\App\Accounting\AntreanPersetujuan::ambang()) }} menunggu persetujuan pimpinan.</li>
    <li><strong>Bayar</strong> dari kas/bank. Slip PDF dapat diunduh setelah posting.</li>
</ol>
<h3>Aturan honor</h3>
<ul>
    <li>Honor = jumlah sesi mengajar × tarif per jam yang berlaku pada bulan itu.</li>
    <li>Prioritas tarif: khusus pegawai → status kepegawaian → unit → umum.</li>
    <li>Cicilan pinjaman pegawai yang aktif dipotong otomatis.</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> ustadz tetap mengajar 5 sesi, tarif status "tetap" Rp30.000 → honor Rp150.000. Ditambah gaji pokok Rp1.000.000 dan transport Rp10.000 × 3 hari hadir → bruto Rp1.180.000.</div>
