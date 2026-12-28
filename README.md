# Gayuhnet Central Ticketing System

Aplikasi manajemen tiket gangguan terpusat berbasis Laravel 13 yang terintegrasi dengan instansi billing ISP (CodeIgniter 3 / Gayuh Billing). Dilengkapi filter periode tiket, pemetaan GPS pelanggan & ODP, manajemen port splitter, diagnostik ping MikroTik, notifikasi Telegram per grup teknisi, backup database lokal, serta ekspor laporan resmi.

---

## Fitur Utama

- **Direktori Tiket & Filter Periode**: Pencarian global, filter status (`Pending`, `Dalam Proses`, `Selesai`), instansi billing, teknisi, grup teknisi, serta filter periode (**Semua waktu**, **Harian / tanggal**, **Mingguan**, **Bulanan**, **Rentang tanggal**) yang terhubung langsung ke tombol ekspor.
- **Integrasi Multi-Billing**: Sinkronisasi data pelanggan, koordinat GPS, ODP, dan callback webhook tiket secara asinkron via Queue dari seluruh instansi billing.
- **Peta Pelanggan & Peta ODP (Leaflet)**: Visualisasi sebaran pelanggan dan titik ODP dengan cluster marker, mode pilih koordinat di peta, foto fisik ODP, alokasi port splitter, dan deteksi konflik port.
- **Diagnostik Jaringan Pelanggan**: Pemeriksaan sesi aktif PPPoE/Queue MikroTik dan ping ICMP aman (terproteksi validasi IP & argumen proses).
- **Grup Teknisi & Notifikasi Telegram**: Pengelompokan tim teknisi dengan pengiriman notifikasi tiket otomatis ke grup atau Forum Topic ID Telegram, lengkap dengan tombol uji koneksi bot.
- **Ekspor Laporan**: Unduh rekapitulasi tiket sesuai filter aktif dalam format **CSV** (UTF-8 BOM + proteksi CSV injection), **Excel (.xlsx)**, dan **PDF** (A4 landscape).
- **Backup Database & Log Aktivitas**: Pembuatan backup `.sql` / `.sql.gz` (mysqldump dengan fallback PHP PDO), pembersihan retensi otomatis, dan pencatatan riwayat aktivitas.
- **Role-Based Access Control (RBAC)**:
  - **Admin**: Akses penuh seluruh modul, kelola pengguna, grup teknisi, backup database, dan hapus ODP.
  - **Operator**: Manajemen tiket, penugasan teknisi, sinkronisasi billing, dan pembaruan koordinat/ODP.
  - **Teknisi**: Akses terbatas pada tiket yang ditugaskan, lihat peta/ODP, dan unggah foto fisik ODP lapangan.
- **Sistem Desain Gayuhnet**: Antarmuka responsif mode terang & gelap yang memenuhi standar kontras WCAG AA, lengkap dengan tampilan kartu mobile dan navigasi bawah mobile (spesifikasi di [DESIGN.md](DESIGN.md)).

---

## Prasyarat Sistem

- **PHP**: `>= 8.3` (direkomendasikan **PHP 8.4** dengan ekstensi `mysql`, `mbstring`, `xml`, `zip`, `curl`, `gd`, `bcmath`, `intl`, `sqlite3`, dan opsional `redis`)
- **Composer**: `>= 2.x`
- **Node.js & NPM**: **Node.js `>= 20.19`** (direkomendasikan **Node.js 22 LTS**, dibutuhkan oleh Vite 8 & Tailwind CSS v4)
- **Database**: MariaDB 10.11+ / MySQL 8.0+ (atau SQLite untuk pengembangan lokal)

---

## Pengembangan Lokal (Quick Start)

```bash
# 1. Clone repositori
git clone https://github.com/garxpuji/ticketing.git central-ticketing
cd central-ticketing

# 2. Pasang dependensi PHP dan Node.js
composer install
npm ci

# 3. Salin konfigurasi environment dan buat application key
cp .env.example .env
php artisan key:generate

# 4. Atur koneksi database di .env, lalu jalankan migrasi, seeder, dan storage link
php artisan migrate --seed
php artisan storage:link

# 5. Build aset frontend (atau gunakan `npm run dev` untuk HMR lokal)
npm run build

# 6. Jalankan server lokal (lewati jika menggunakan Laravel Herd / Valet)
php artisan serve
```

> **Catatan Laravel Herd / Valet**: Jika menjalankan `npm run dev`, pastikan `APP_ENV=local` pada `.env` agar middleware [SecurityHeaders.php](app/Http/Middleware/SecurityHeaders.php) mengizinkan origin Vite HMR (`public/hot`). Saat selesai pengembangan, hentikan `npm run dev` dan jalankan `npm run build` agar `public/hot` terhapus.

### Akun Default Seeder (Lokal)

| Peran | Email | Password |
| :--- | :--- | :--- |
| Admin | `admin@central.local` | `password` |
| Operator | `operator@central.local` | `password` |
| Teknisi | `teknisi1@central.local` | `password` |

Akun di atas hanya dibuat saat `APP_ENV=local`. Di produksi, seeder membuat satu admin (`admin@central.local`) dengan password acak yang tampil sekali di terminal.

Untuk mengganti API key billing: `php artisan billing:rotate-key TENANT_CODE`, atau `--weak` untuk semua key lama yang mudah ditebak. Pasang key baru di `application/config/central.php` pada server billing terkait.

### Menjalankan Pengujian

```bash
php artisan test
```

---

## Langkah Deploy Produksi (Ringkas)

Untuk instalasi server dari nol (OS, Nginx, PHP 8.4-FPM, MariaDB, Certbot SSL, UFW, Supervisor, dan Cron), ikuti panduan lengkap di bagian **Dokumentasi Server** di bawah. Ringkasan langkah deploy aplikasi di server Linux (`/var/www/central-ticketing`):

### 1. Clone Repositori & Siapkan Environment

```bash
cd /var/www
git clone https://github.com/garxpuji/ticketing.git central-ticketing
cd /var/www/central-ticketing

cp .env.example .env
nano .env
```

Parameter wajib pada `.env` produksi:

```ini
APP_NAME="Gayuhnet Central Ticketing"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://tiket.domain-anda.com
APP_TIMEZONE=Asia/Jakarta

CORS_ALLOWED_ORIGINS=https://tiket.domain-anda.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=central_ticket
DB_USERNAME=ticket_user
DB_PASSWORD=ganti_password_kuat

SESSION_DRIVER=database
SESSION_LIFETIME=120
# Set true setelah HTTPS/SSL aktif (gunakan false sementara jika masih HTTP)
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database

TELEGRAM_BOT_TOKEN=
TELEGRAM_GROUP_CHAT_ID=
TELEGRAM_VERIFY_SSL=true

BILLING_VERIFY_SSL=true
```

### 2. Instal Dependensi, Build Aset & Migrasi Database

```bash
# Dependensi PHP produksi
composer install --no-dev --optimize-autoloader

# Generate key & symlink storage publik (wajib untuk foto ODP)
php artisan key:generate --force
php artisan storage:link

# Pastikan tidak ada sisa public/hot, lalu build aset produksi
rm -f public/hot
npm ci
npm run build

# Jalankan migrasi tabel
php artisan migrate --force

# (Opsional, khusus fresh install) Seed akun awal dan master ODP
php artisan db:seed --force
php artisan db:seed --class=ProductionOdpSeeder --force
```

### 3. Hak Akses Direktori & Cache Produksi

```bash
sudo chown -R $USER:www-data /var/www/central-ticketing
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache

php artisan optimize:clear
php artisan optimize
```

### 4. Queue Worker (Supervisor) & Scheduler (Cron)

Jalankan worker melalui Supervisor agar webhook billing, broadcast ODP, dan sinkronisasi pelanggan berjalan di background:

```ini
[program:central-ticketing-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/central-ticketing/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/central-ticketing/storage/logs/worker.log
stopwaitsecs=3600
```

Tambahkan entri cron untuk user `www-data` (`sudo crontab -u www-data -e`):

```cron
* * * * * cd /var/www/central-ticketing && php artisan schedule:run >> /dev/null 2>&1
```

---

## Prosedur Update Rilis di Server Produksi

```bash
cd /var/www/central-ticketing

php artisan down
git pull origin main

composer install --no-dev --optimize-autoloader
rm -f public/hot
npm ci
npm run build

php artisan migrate --force
php artisan optimize:clear
php artisan optimize

sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache

php artisan queue:restart
sudo supervisorctl restart central-ticketing-worker:*
php artisan up
```

### Troubleshooting Cepat Deploy

- **Tampilan polos / CSS tidak termuat**: Pastikan file `public/hot` tidak ada (`rm -f public/hot`), jalankan `npm run build`, dan bersihkan cache view (`php artisan view:clear`).
- **Error `419 Page Expired` saat login**: Periksa kesesuaian `APP_URL`, pastikan `SESSION_SECURE_COOKIE=false` jika belum memakai HTTPS, dan pastikan folder `storage/framework/sessions` dapat ditulis oleh `www-data`.
- **Foto ODP tidak muncul (404)**: Jalankan ulang `php artisan storage:link` dan pastikan direktori `storage/app/public` dimiliki `www-data`.

---

## Dokumentasi Server & Integrasi

1. **[Panduan Instalasi Server Ubuntu 24/26 LTS](docs/TUTORIAL_INSTALL_UBUNTU_24_26.md)** (salinan root: [TUTORIAL_INSTALL_UBUNTU_24_26.md](TUTORIAL_INSTALL_UBUNTU_24_26.md))
2. **[Panduan Instalasi Server Debian 13 (Trixie)](docs/TUTORIAL_INSTALL_DEBIAN_13.md)** (salinan root: [TUTORIAL_INSTALL_DEBIAN_13.md](TUTORIAL_INSTALL_DEBIAN_13.md))
3. **[Panduan Integrasi REST API CodeIgniter 3 Billing](docs/CI3_REST_API_INTEGRATION_GUIDE.md)**
4. **[Panduan Koneksi & Setup Redis](docs/PANDUAN_KONEKSI_REDIS.md)** (salinan root: [TUTORIAL_KONEKSI_REDIS.md](TUTORIAL_KONEKSI_REDIS.md))
5. **[Panduan Migrasi Database](TUTORIAL_MIGRASI_DATABASE.md)**
6. **[Spesifikasi Sistem Desain Gayuhnet](DESIGN.md)**

---

## Lisensi

Proyek ini menggunakan lisensi MIT.
