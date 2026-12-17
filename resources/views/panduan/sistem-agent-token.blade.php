<p>Token menyambungkan AI agent (Claude Code, Hermes, atau klien MCP lain) ke data pondok lewat <code>/mcp</code>.</p>
<h3>Langkah</h3>
<ol>
    <li>Ketuk <strong>Buat token agent</strong>, beri nama dan pilih <strong>penanggung jawab</strong> (akun staf aktif).</li>
    <li>Centang <strong>skop</strong> seperlunya. Izin agent = izin penanggung jawab ∩ skop.</li>
    <li>Pilih <strong>Boleh langsung s.d.</strong>: R0 (baca saja) atau R1 (tulis ringan yang dapat diurungkan 24 jam).</li>
    <li>Salin token dan konfigurasi klien yang tampil. Token <strong>hanya tampil sekali</strong>.</li>
</ol>
<h3>Perlu diketahui</h3>
<ul>
    <li><x-nq.risiko risiko="R2" ringkas /> tindakan berdampak luas (terbitkan pengumuman/tagihan, verifikasi pembayaran) selalu masuk <strong>Antrean Persetujuan</strong>.</li>
    <li><x-nq.risiko risiko="R3" ringkas /> pengaturan, hapus data, token, dan jurnal tidak pernah tersedia untuk agent.</li>
    <li>Kuota harian & batas per menit menahan agent yang “kebablasan”. <strong>Hentikan semua agent</strong> mencabut seluruh token seketika.</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> “Asisten Tata Usaha” — penanggung jawab Admin Unit, skop baca + <code>tiket:answer</code> + <code>pengumuman:draft</code>, risiko maks R1, berlaku 30 hari.</div>
