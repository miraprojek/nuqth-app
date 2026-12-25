# Instalasi di server

Panduan untuk Ubuntu 24.04 dengan Nginx, PHP 8.4, dan MySQL 8. Contoh memakai alamat `namapondok.contoh.id` dan folder `/var/www/nuqth`. Panduan ini belum pernah dijalankan utuh di VPS; butir bertanda **Wajib di server** di bagian akhir harus dibuktikan saat pemasangan.

Ukuran awal yang disarankan SPEC: 2 vCPU dan RAM 4 GB. Pustaka di `composer.lock` membutuhkan PHP 8.4 walaupun `composer.json` menulis `^8.3`.

## 1. Paket

Ubuntu 24.04 membawa PHP 8.3, jadi PHP 8.4 diambil dari PPA `ondrej/php`.

```bash
sudo add-apt-repository ppa:ondrej/php
sudo apt update
sudo apt install nginx mysql-server redis-server supervisor certbot unzip git \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-redis php8.4-mbstring php8.4-xml php8.4-curl \
  php8.4-zip php8.4-gd php8.4-intl php8.4-bcmath
```

Pasang juga Composer 2 dan Node.js 22 (Node hanya untuk membangun aset).

## 2. Basis data

```sql
CREATE DATABASE nuqth CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'nuqth'@'localhost' IDENTIFIED BY 'ganti-dengan-sandi-acak';
GRANT ALL ON nuqth.* TO 'nuqth'@'localhost';
```

## 3. Kode dan aset

```bash
sudo mkdir -p /var/www/nuqth && sudo chown $USER /var/www/nuqth
git clone <alamat-repositori> /var/www/nuqth && cd /var/www/nuqth
composer install --no-dev --optimize-autoloader
npm ci && npm run build
sudo chown -R www-data:www-data storage bootstrap/cache
```

## 4. `.env`

```bash
cp .env.example .env
sudo chown www-data:www-data .env && sudo chmod 600 .env
```

Isi `DB_*`, lalu ganti nilai sesuai blok **PRODUCTION** di akhir berkas itu. Yang paling sering terlewat:

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`
- `SESSION_SECURE_COOKIE=true`
- `AI_URUTAN` tanpa `fake`
- `DB_QUEUE_RETRY_AFTER` dan `REDIS_QUEUE_RETRY_AFTER` 360, supaya cetak massal tidak dijalankan dua kali
- `TRUSTED_PROXIES` hanya bila ada proxy di depan Nginx ini
- `CADANGAN_FOLDER_LUAR`

## 5. Pasang aplikasi

```bash
sudo -u www-data php artisan key:generate
sudo -u www-data php artisan pondok:install
```

**Salin `APP_KEY` ke tempat aman di luar server sekarang.** Tanpa kunci itu, backup dan data terenkripsi tidak bisa dibuka (lihat [RESTORE.md](RESTORE.md)).

`pondok:install` membuat tabel, data bawaan (peran, COA, pengaturan), identitas pondok, unit pertama, dan Super Admin. Perintah ini aman diulang: yang sudah ada dilewati. Sandi sementara Super Admin tampil satu kali dan wajib diganti saat pertama masuk.

Pemasangan otomatis memakai opsi, dan sandi lewat variabel lingkungan, bukan argumen:

```bash
read -rs NUQTH_ADMIN_PASSWORD && export NUQTH_ADMIN_PASSWORD
sudo --preserve-env=NUQTH_ADMIN_PASSWORD -u www-data php artisan pondok:install --no-interaction \
  --nama="Pondok Contoh" --yayasan="Yayasan Contoh" --alamat="Jl. Contoh 1" \
  --unit-kode=SMP --unit-nama="SMP Contoh" --unit-jenjang=smp \
  --admin-nama="Admin" --admin-email=admin@contoh.id
unset NUQTH_ADMIN_PASSWORD
```

Jenjang: `diniyah`, `tmi`, `smp`, `mts`, `sma`, `ma`, `smk`.

## 6. Cache

```bash
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
sudo -u www-data php artisan filament:optimize
```

Setelah `config:cache`, perubahan `.env` baru berlaku bila perintah itu diulang.

## 7. PHP-FPM dan OPcache

`/etc/php/8.4/fpm/conf.d/99-nuqth.ini`:

```ini
upload_max_filesize = 60M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 60
expose_php = Off
opcache.enable = 1
opcache.memory_consumption = 256
opcache.max_accelerated_files = 30000
opcache.validate_timestamps = 0
```

OPcache wajib aktif. Tanpa OPcache, satu panggilan MCP pada uji 13A memakan sekitar 0,85 detik. Karena `validate_timestamps = 0`, PHP-FPM harus dimuat ulang setiap selesai deploy.

## 8. HTTPS

Satu pondok satu subdomain, dengan sertifikat wildcard supaya subdomain baru langsung aman. Wildcard hanya bisa lewat DNS-01, jadi pasang plugin Certbot milik penyedia DNS. Contoh untuk Cloudflare:

```bash
sudo apt install python3-certbot-dns-cloudflare
sudo certbot certonly --dns-cloudflare --dns-cloudflare-credentials /root/.cloudflare.ini \
  -d contoh.id -d '*.contoh.id' --deploy-hook "systemctl reload nginx"
sudo certbot renew --dry-run
```

Berkas kredensial DNS wajib `chmod 600`. Aplikasi mengirim HSTS dengan `includeSubDomains`: semua subdomain di bawah alamat aplikasi harus HTTPS.

## 9. Nginx

`/etc/nginx/sites-available/nuqth`:

```nginx
# Longgar karena beberapa agent bisa berada di satu server; batas per token ada di aplikasi.
limit_req_zone $binary_remote_addr zone=nuqth_mcp:10m rate=20r/s;

server {
    listen 80;
    server_name namapondok.contoh.id;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name namapondok.contoh.id;
    root /var/www/nuqth/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/contoh.id/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/contoh.id/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;

    server_tokens off;
    client_max_body_size 64m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /mcp {
        limit_req zone=nuqth_mcp burst=40 nodelay;
        limit_req_status 429;
        try_files $uri /index.php?$query_string;
    }

    # Berkas unggahan publik tidak melewati Laravel. `sandbox` mencegah skrip di dalam SVG berjalan,
    # dan `^~` mencegah berkas .php di folder ini dijalankan.
    location ^~ /storage/ {
        add_header Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; sandbox" always;
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri /index.php?$query_string;
    }

    location ^~ /build/ {
        add_header Cache-Control "public, max-age=31536000, immutable";
        add_header X-Content-Type-Options "nosniff" always;
        try_files $uri =404;
    }

    # Hanya index.php yang boleh dijalankan.
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_read_timeout 90s;
    }

    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/nuqth /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx php8.4-fpm
```

## 10. Pekerja antrean (Supervisor)

`/etc/supervisor/conf.d/nuqth-antrean.conf`:

```ini
[program:nuqth-antrean]
command=php /var/www/nuqth/artisan queue:work --sleep=3 --tries=3 --timeout=330 --max-time=3600
process_name=%(program_name)s_%(process_num)02d
numprocs=2
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=340
redirect_stderr=true
stdout_logfile=/var/www/nuqth/storage/logs/antrean.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
```

Urutannya harus tetap: batas job (300) < `--timeout` (330) < `*_QUEUE_RETRY_AFTER` (360).

## 11. Penjadwal (cron)

`/etc/cron.d/nuqth`:

```cron
* * * * * www-data cd /var/www/nuqth && php artisan schedule:run >> /dev/null 2>&1
```

Penjadwal menjalankan backup, notifikasi, penutupan sesi CBT, dan pembersihan token.

## 12. Periksa

Tunggu lima menit supaya penjadwal dan antrean sempat berdetak, lalu:

```bash
sudo -u www-data php artisan pondok:periksa
```

Perintah ini keluar dengan kode 1 bila ada syarat wajib yang gagal, jadi bisa dipakai di skrip deploy.

## Memperbarui aplikasi

```bash
cd /var/www/nuqth
sudo -u www-data php artisan cadangan:buat
sudo -u www-data php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan db:seed --class=ProductionSeeder --force
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
sudo -u www-data php artisan filament:optimize
sudo -u www-data php artisan queue:restart
sudo systemctl reload php8.4-fpm
sudo -u www-data php artisan up
sudo -u www-data php artisan pondok:periksa
```

`ProductionSeeder` mendaftarkan izin dan pengaturan baru tanpa menimpa yang sudah diubah pondok.

## Checklist setelah deploy

- [ ] `pondok:periksa` tanpa GAGAL, dan setiap peringatan sudah dipahami.
- [ ] `APP_KEY` dan `.env` tersimpan di luar server, terpisah dari backup.
- [ ] Super Admin sudah mengganti sandi dan memasang verifikasi dua langkah.
- [ ] Identitas pondok, logo, dan rekening sudah lengkap di Pengaturan.
- [ ] `NUQTH_ADMIN_PASSWORD` dan `DEMO_ADMIN_*` tidak ada di `.env`.

**Wajib di server** (tidak bisa dibuktikan di laptop):

- [ ] `http://` dialihkan ke `https://`, dan `curl -sI https://namapondok.contoh.id/` memuat `Strict-Transport-Security`, `Content-Security-Policy`, dan `X-Content-Type-Options`.
- [ ] `curl -sI` ke satu berkas di `/storage/` memuat `Content-Security-Policy` dengan `sandbox`.
- [ ] `/.env` dan `/storage/coba.php` tidak menampilkan isi atau menjalankan apa pun.
- [ ] Cookie sesi bertanda `Secure`, `HttpOnly`, dan `SameSite=Lax`.
- [ ] `certbot renew --dry-run` berhasil.
- [ ] Setelah server dinyalakan ulang, `pondok:periksa` tetap lulus.
- [ ] Arsip backup muncul di folder luar, dan satu uji pulih dari sana berhasil ([RESTORE.md](RESTORE.md)).
- [ ] `/mcp` tanpa token menjawab 401 lewat HTTPS, dan satu agent berhasil tersambung.
- [ ] Email kode masuk, satu pesan WhatsApp, dan satu pembayaran uji sampai.
