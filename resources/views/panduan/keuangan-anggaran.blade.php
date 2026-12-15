<p>Anggaran tahunan (RAPBS) dan RKAS Dana BOS. Realisasi dibaca langsung dari jurnal, jadi tidak perlu diinput ulang.</p>
<h3>Aturan</h3>
<ul>
    <li>Anggaran disusun bendahara dan <strong>disahkan oleh pejabat lain</strong> (Mudir). Setelah disahkan, anggaran terkunci.</li>
    <li>RKAS BOS hanya tersedia bila modul Dana BOS aktif. Belanja honor dibatasi {{ pengaturan('bos.batas_honor_persen_swasta', 40) }}% dari pagu (swasta) atau {{ pengaturan('bos.batas_honor_persen_negeri', 20) }}% (negeri).</li>
    <li>Realisasi BOS dicatat sebagai dana dengan pembatasan dan tidak boleh melebihi sisa baris RKAS.</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> pagu BOS Rp100.000.000 di pondok swasta → baris honor paling banyak Rp40.000.000.</div>
