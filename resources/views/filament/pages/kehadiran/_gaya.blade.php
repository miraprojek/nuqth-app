{{-- Gaya layar kehadiran mobile-first (tanpa tema Tailwind khusus panel; lihat D-037). --}}
<style>
    .nq { --nq-hadir:#059669; --nq-sakit:#0284c7; --nq-izin:#d97706; --nq-alpa:#dc2626; --nq-dispensasi:#64748b;
          --nq-garis:#e5e7eb; --nq-latar:#fff; --nq-redup:#6b7280; --nq-teks:#111827; color:var(--nq-teks); }
    .dark .nq { --nq-garis:#374151; --nq-latar:#18181b; --nq-redup:#9ca3af; --nq-teks:#f3f4f6; }
    .nq * { box-sizing:border-box; }
    .nq-daftar { display:flex; flex-direction:column; gap:.75rem; }
    .nq-kartu { display:block; background:var(--nq-latar); border:1px solid var(--nq-garis); border-radius:.875rem; padding:1rem; text-decoration:none; color:inherit; }
    a.nq-kartu:active { transform:scale(.99); }
    .nq-kartu-atas { display:flex; justify-content:space-between; gap:.5rem; align-items:flex-start; }
    .nq-jam { font-variant-numeric:tabular-nums; font-weight:700; font-size:1.05rem; }
    .nq-judul { font-weight:600; font-size:1rem; margin-top:.15rem; }
    .nq-redup { color:var(--nq-redup); font-size:.85rem; }
    .nq-lencana { display:inline-flex; align-items:center; gap:.25rem; border-radius:999px; padding:.15rem .6rem; font-size:.75rem; font-weight:600; white-space:nowrap; }
    .nq-l-merah { background:#fee2e2; color:#991b1b; } .nq-l-hijau { background:#d1fae5; color:#065f46; }
    .nq-l-kuning { background:#fef3c7; color:#92400e; } .nq-l-abu { background:#f3f4f6; color:#374151; } .nq-l-biru { background:#e0f2fe; color:#075985; }
    .dark .nq-l-merah { background:#7f1d1d; color:#fecaca; } .dark .nq-l-hijau { background:#064e3b; color:#a7f3d0; }
    .dark .nq-l-kuning { background:#78350f; color:#fde68a; } .dark .nq-l-abu { background:#374151; color:#e5e7eb; } .dark .nq-l-biru { background:#0c4a6e; color:#bae6fd; }
    .nq-bagian { font-weight:700; font-size:.8rem; letter-spacing:.04em; text-transform:uppercase; color:var(--nq-redup); margin:1.25rem 0 .5rem; }
    .nq-kosong { text-align:center; padding:2rem 1rem; color:var(--nq-redup); border:1px dashed var(--nq-garis); border-radius:.875rem; }

    /* Layar absen kelas */
    .nq-alat { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:.75rem; }
    .nq-tombol { min-height:44px; padding:.55rem .9rem; border-radius:.625rem; border:1px solid var(--nq-garis); background:var(--nq-latar); color:inherit; font-weight:600; font-size:.9rem; cursor:pointer; }
    .nq-tombol-utama { background:var(--nq-hadir); border-color:var(--nq-hadir); color:#fff; }
    .nq-tombol[disabled] { opacity:.6; cursor:wait; }
    .nq-baris { background:var(--nq-latar); border:1px solid var(--nq-garis); border-radius:.75rem; padding:.6rem .7rem; }
    .nq-baris-atas { display:flex; justify-content:space-between; align-items:center; gap:.5rem; }
    .nq-nama { font-weight:600; font-size:.95rem; line-height:1.2; }
    .nq-pilih { display:grid; grid-template-columns:repeat(5, 1fr); gap:.35rem; margin-top:.5rem; }
    .nq-pilih button { min-height:44px; border-radius:.55rem; border:1.5px solid var(--nq-garis); background:transparent; color:var(--nq-redup); font-weight:700; font-size:1rem; cursor:pointer; touch-action:manipulation; }
    .nq-pilih button.aktif-hadir { background:var(--nq-hadir); border-color:var(--nq-hadir); color:#fff; }
    .nq-pilih button.aktif-sakit { background:var(--nq-sakit); border-color:var(--nq-sakit); color:#fff; }
    .nq-pilih button.aktif-izin { background:var(--nq-izin); border-color:var(--nq-izin); color:#fff; }
    .nq-pilih button.aktif-alpa { background:var(--nq-alpa); border-color:var(--nq-alpa); color:#fff; }
    .nq-pilih button.aktif-dispensasi { background:var(--nq-dispensasi); border-color:var(--nq-dispensasi); color:#fff; }
    .nq-rinci { margin-top:.5rem; display:flex; flex-direction:column; gap:.4rem; }
    .nq-input { width:100%; min-height:44px; padding:.5rem .7rem; border-radius:.55rem; border:1px solid var(--nq-garis); background:transparent; color:inherit; font-size:1rem; }
    textarea.nq-input { min-height:4.5rem; }
    .nq-bawah { position:sticky; bottom:0; z-index:20; margin:1rem -.25rem 0; padding:.65rem .25rem calc(.65rem + env(safe-area-inset-bottom)); background:linear-gradient(to top, var(--nq-latar) 75%, transparent); }
    .nq-bawah-isi { display:flex; align-items:center; gap:.75rem; }
    .nq-hitung { flex:1; display:flex; gap:.6rem; flex-wrap:wrap; font-size:.85rem; font-weight:600; font-variant-numeric:tabular-nums; }
    .nq-simpan { min-height:52px; padding:.7rem 1.4rem; font-size:1.05rem; }
    .nq-pindai { position:fixed; inset:0; z-index:60; background:rgba(0,0,0,.92); display:flex; flex-direction:column; align-items:center; justify-content:center; gap:1rem; padding:1rem; color:#fff; }
    .nq-pindai video { width:100%; max-width:28rem; border-radius:1rem; background:#000; }
    .nq-toast { min-height:1.5rem; font-weight:600; text-align:center; }
    .nq-label { font-weight:600; font-size:.85rem; margin-bottom:.25rem; display:block; }
    @media (min-width: 768px) {
        .nq-baris-hp { display:grid; grid-template-columns:1fr 18rem; align-items:center; gap:.75rem; }
        .nq-baris-hp .nq-pilih { margin-top:0; }
    }
</style>
