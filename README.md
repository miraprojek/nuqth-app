# NUQTH APP

Sistem Informasi Manajemen Pondok Pesantren + server MCP untuk AI agent.
Spesifikasi: [docs/SPEC.md](docs/SPEC.md) · Progres: [PROGRESS.md](PROGRESS.md) · Keputusan: [docs/DECISIONS.md](docs/DECISIONS.md)

## Kebutuhan
PHP 8.3+ (ekstensi `intl`, `pdo_mysql`, `mbstring`, `zip`, `bcmath`), Composer 2, Node 20+, MySQL 8 / MariaDB 10.11+.

## Memulai (lokal)
```bash
composer install
cp .env.example .env        # isi DB_USERNAME / DB_PASSWORD
php artisan key:generate
php artisan migrate:fresh --seed
npm install && npm run build
php artisan serve           # http://127.0.0.1:8000/admin
```
Rekaman setoran (Tahap 12E-3) memerlukan batas unggah PHP yang lebih besar dari bawaan. Di `php.ini` server:
```ini
upload_max_filesize=12M
post_max_size=14M
```
Tanpa itu aplikasi tetap berjalan, tetapi batas rekaman mengikuti PHP (bawaan 2 MB). Nginx: `client_max_body_size 14M`. Mikrofon hanya aktif di HTTPS atau `localhost`.

Setelah memperbarui kode di server yang sudah berisi data: `php artisan migrate --force`, lalu `php artisan db:seed --class=PeranSeeder --force` supaya izin baru terdaftar. Bila bagan akun bawaan bertambah (misalnya Tahap 12F-2), jalankan juga `php artisan db:seed --class=KeuanganBawaanSeeder --force`; akun yang sudah ada tidak ditimpa.

Akun demo: `admin@nuqth.test`, sandi dari `DEMO_ADMIN_PASSWORD` di `.env`.

## Perintah
- Test: `php artisan test --parallel`
- Gaya & analisis: `./vendor/bin/pint && ./vendor/bin/phpstan analyse`
