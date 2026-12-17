<p>Pantau pemakaian AI (AI Tutor, Pemandu AI, Pusat Bantuan, agent MCP) dan biayanya bulan ini.</p>
<h3>Langkah</h3>
<ol>
    <li>Lihat KPI: panggilan hari ini, token & <strong>biaya bulan ini</strong>, sisa anggaran.</li>
    <li>Periksa status penyedia: <x-nq.status jenis="ok">Siap</x-nq.status>, <x-nq.status jenis="warn">Istirahat</x-nq.status> (sirkuit terbuka), atau belum terpasang.</li>
    <li>Pemegang izin atur: ketuk <strong>Ubah pengaturan</strong> untuk urutan penyedia, kuota harian, anggaran, aktif/nonaktif AI Tutor & Pemandu.</li>
</ol>
<h3>Perlu diketahui</h3>
<ul>
    <li>Kunci API hanya diisi di berkas <code>.env</code> server, tidak pernah lewat layar ini.</li>
    <li>Saat anggaran habis atau semua penyedia istirahat, AI beralih ke jawaban lokal (Pusat Bantuan & peta fitur).</li>
</ul>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> urutan <code>groq,openai,gemini</code>, kuota AI Tutor 20/hari, anggaran Rp 500.000/bulan.</div>
