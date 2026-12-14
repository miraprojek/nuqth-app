<p>Catatan kunjungan UKS/Poskestren. Data medis terenkripsi dan disamarkan di log audit.</p>
<h3>Langkah</h3>
<ol>
    <li><strong>Catat kunjungan</strong>: {{ mb_strtolower(istilah('santri')) }}, keluhan, suhu, tindakan, dan obat.</li>
    <li>Bila sudah selesai, isi <strong>kondisi pulang</strong>; bila masih dirawat, biarkan kosong lalu pakai <strong>Selesaikan</strong> nanti.</li>
    <li>Kondisi <strong>Dijemput {{ mb_strtolower(istilah('wali')) }}</strong> dan <strong>Dirujuk RS</strong> otomatis ditandai <strong>Prioritas</strong> (ikon segitiga merah).</li>
</ol>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> keluhan demam, suhu 38,7 °C, paracetamol 500 mg, kondisi pulang "Dijemput {{ mb_strtolower(istilah('wali')) }}" → Prioritas.</div>
