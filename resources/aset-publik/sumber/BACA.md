# Foto sumber Portal Publik

Taruh foto pondok asli di folder ini, lalu jalankan `php artisan publik:aset-demo --paksa`.

- Nama berawalan `hero` (3 foto lanskap, mis. `hero-1.jpg`), `kartu` (8 foto, potret 203:268 akan dipotong otomatis),
  `pendukung` (4 foto) dipetakan sesuai awalan dan urutan alami. Nama lain mengisi slot kosong berurutan.
- Tekstur awan kustom (putih di atas hitam): `awan.png`/`awan.webp` untuk ketiga lapis, atau
  `awan-bawah-1`, `awan-bawah-2`, `awan-atas` per lapis.
- Format JPG/PNG/WebP, maks. 40 megapiksel. Hasilnya WebP di `public/images/publik/demo/`.
- Foto ini hanya cadangan saat Galeri Pondok kosong; foto resmi tetap dikelola admin di menu Galeri Pondok.
