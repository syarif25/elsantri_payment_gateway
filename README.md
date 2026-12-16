# SPP Payment Gateway (Pull Middleware)

Layanan API-only Laravel untuk menarik data santri serta riwayat transaksi angsuran (UTAP, SPP, Biaya Lain) dari API Vendor Bank secara terjadwal, menyimpannya ke database lokal GCP, dan meneruskannya ke VPS Aplikasi Registrasi Ujian.

## Persyaratan Sistem

- PHP 8.3+
- Composer 2.x
- MariaDB / MySQL (engine InnoDB, charset `utf8mb4`)
- Nginx, Cron, dan Supervisor (untuk worker mode `PEAK`)

## Langkah Instalasi

1. Pasang dependensi Composer:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
2. Salin konfigurasi environment dan buat kunci aplikasi:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
3. Sesuaikan konfigurasi database, API vendor, dan VPS registrasi di `.env`.
4. Jalankan migrasi database:
   ```bash
   php artisan migrate
   ```
5. Cache konfigurasi untuk production:
   ```bash
   php artisan config:cache
   php artisan route:cache
   ```

## Konfigurasi `.env`

```env
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=spp_gateway
DB_USERNAME=root
DB_PASSWORD=

VENDOR_BASE_URL=https://api-vendor.example.com
VENDOR_API_TOKEN=token-bearer-vendor
VENDOR_TIMEOUT=15

VPS_REGISTRASI_URL=https://registrasi.example.com/api/internal/sinkron-pembayaran
VPS_INTERNAL_TOKEN=token-internal-rahasia
VPS_ALLOWED_IPS=127.0.0.1,203.0.113.10
VPS_TIMEOUT=10

SINKRON_TAPEL_AKTIF=2026/2027
SINKRON_MODE_DEFAULT=NORMAL
SINKRON_INTERVAL_NORMAL_MENIT=15
SINKRON_INTERVAL_PEAK_DETIK=5
SINKRON_LIMIT_BACKFILL=100
```

## Perintah Artisan

- Tarik data awal / backfill sebelum registrasi ujian dibuka:
  ```bash
  php artisan sinkron:tarik-awal --tapel=2026/2027
  ```
- Tarik pembaruan data berkala (satu kali eksekusi):
  ```bash
  php artisan sinkron:tarik-berkala
  ```
- Worker polling berkelanjutan untuk Supervisor saat mode `PEAK` (jeda 5-10 detik):
  ```bash
  php artisan sinkron:tarik-berkala --worker
  ```
- Kirim ulang baris `sync_logs` yang tertunda (`forwarded_at IS NULL`) dengan exponential backoff:
  ```bash
  php artisan sinkron:kirim-ulang
  ```
- Entri cron production untuk Laravel Scheduler (menjalankan mode `NORMAL` tiap 15-30 menit dan `sinkron:kirim-ulang` tiap menit):
  ```cron
  * * * * * cd /var/www/spp-gateway && php artisan schedule:run >> /dev/null 2>&1
  ```

## Endpoint API

- `GET /api/v1/health` : pemeriksaan status layanan dan database.
- `GET /api/v1/internal/sinkron/status` : status mode sinkronisasi dan antrean tertunda (wajib IP Whitelist VPS + header `X-Internal-Token`).
- `POST /api/v1/internal/sinkron/mode` : ubah mode `NORMAL` atau `PEAK` dengan payload JSON `{"mode":"PEAK","tapel":"2026/2027"}` (wajib IP Whitelist VPS + header `X-Internal-Token`).

## Pengujian

```bash
php artisan test
```

## Menjalankan dengan Docker (BE + MariaDB)

1. Pastikan konfigurasi database di `.env` mengarah ke service `db`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=db
   DB_PORT=3306
   DB_DATABASE=spp_gateway
   DB_USERNAME=spp_user
   DB_PASSWORD=spp_password
   ```
2. Build dan jalankan seluruh container (`app`, `web`, `worker`, `db`):
   ```bash
   docker compose up -d --build
   ```
3. Jalankan migrasi database di dalam container `app`:
   ```bash
   docker compose exec app php artisan migrate
   docker compose restart worker
   ```
4. Akses API melalui `http://localhost:8090/api/v1/health`, phpMyAdmin melalui `http://localhost:8091`, dan database MariaDB pada `127.0.0.1:3316`.

