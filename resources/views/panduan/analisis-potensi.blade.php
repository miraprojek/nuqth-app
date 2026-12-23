@php($santri = mb_strtolower(istilah('santri')))
<p>Analisis Potensi memetakan delapan kecerdasan majemuk {{ $santri }} dari 80 pernyataan Ya/Tidak. Hasilnya bahan pembinaan, bukan nilai rapor dan bukan diagnosis.</p>
<h3>Alur kerja</h3>
<ul>
    <li><strong>Sesi &amp; Monitor</strong>: buat sesi, pilih kelas, lalu tekan Buka sesi. Kelas tidak bisa diubah setelah sesi dibuka.</li>
    <li>{{ istilah('santri') }} mengisi di Portal, menu Angket potensi. Jawaban tersimpan otomatis.</li>
    <li>Tanpa HP: cetak <strong>Angket kertas</strong>, lalu ketik jawabannya lewat <strong>Input kertas</strong>.</li>
    <li>Angket orang tua, guru, dan gaya belajar (VAK) belum aktif di awal. Aktifkan di <strong>Instrumen &amp; Teks</strong>, lalu buat sesinya sendiri. Hasilnya muncul sebagai triangulasi di Hasil Individu.</li>
</ul>
<h3>Membaca hasil</h3>
<ul>
    <li>Kecerdasan <strong>dominan</strong> mencapai ambang instrumen (bawaan 70%). Bila tidak ada, yang tertinggi dipakai dan ditandai "relatif tertinggi".</li>
    <li>Lencana <strong>Tinjau</strong> berarti jawaban seragam atau diisi terlalu cepat. Bicarakan dulu dengan {{ $santri }}, lalu Reset bila perlu diulang.</li>
    <li><strong>Persentil</strong> membandingkan dengan teman sekelas di sesi yang sama.</li>
    <li><strong>KR-20</strong> menunjukkan apakah butir satu kecerdasan saling sejalan. Butuh minimal 30 lembar agar stabil.</li>
</ul>
<h3>Auto-Grouping</h3>
<p>Kelompok seimbang mencampur kecerdasan dan putra-putri. Kelompok minat mengumpulkan yang serupa. Anggota bisa dipindah sebelum disimpan.</p>
<div class="nq-panduan-contoh"><strong>Contoh:</strong> kelas 7A berisi 24 {{ $santri }}. Bagi menjadi 4 kelompok seimbang untuk proyek IPA, simpan, lalu salin ringkasannya ke grup WhatsApp kelas.</div>
