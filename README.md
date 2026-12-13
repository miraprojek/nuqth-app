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
Akun demo: `admin@nuqth.test`, sandi dari `DEMO_ADMIN_PASSWORD` di `.env`.

## Perintah
- Test: `php artisan test --parallel`
- Gaya & analisis: `./vendor/bin/pint && ./vendor/bin/phpstan analyse`
