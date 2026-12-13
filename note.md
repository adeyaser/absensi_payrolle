# Panduan Deployment & Persyaratan Hosting — Aplikasi Absensi + Payroll (CI4)

Dokumen ini berisi persyaratan server dan langkah-langkah mempublikasikan aplikasi **Absensi** (CodeIgniter 4) ke **Shared Hosting (cPanel)** maupun **VPS**.

---

## 1. Persyaratan Server / Hosting (Requirements)

### Wajib
| Komponen | Spesifikasi Minimum | Catatan |
|---|---|---|
| **PHP** | **8.2 – 8.5** | Teruji di PHP 8.5.12 |
| **Ekstensi PHP** | `intl`, `mbstring`, `mysqli`, `openssl`, `bcmath`, `gd`, `fileinfo`, `json`, `curl`, `zip` | `bcmath` wajib untuk perhitungan uang/payroll tanpa float; `PASSWORD_ARGON2ID` harus aktif |
| **Database** | **MySQL 8.0.16+** (disarankan 8.4 LTS) atau **MariaDB 10.6+** | Teruji di MariaDB 10.11.16. Wajib engine **InnoDB**, charset `utf8mb4` |
| **SSL / HTTPS** | **Wajib aktif** (Let's Encrypt / SSL berbayar) | Browser (Chrome, Safari iOS) **memblokir kamera & GPS** pada domain non-HTTPS |
| **Web Server** | Apache (`mod_rewrite` aktif) atau Nginx | Document Root idealnya mengarah ke folder `public/` |
| **Storage** | Minimal 500 MB (disarankan ≥ 2 GB) | Untuk foto selfie bukti absensi (`writable/uploads/attendance/`) & lampiran cuti (`writable/uploads/requests/`) |
| **Cron Job** | Tersedia di cPanel / Linux crontab | Untuk pengingat persetujuan > 24 jam (`php spark approval:remind`) |

### Opsional (Direkomendasikan)
- **Akses SSH / Terminal** (mempermudah `php spark migrate`, `key:generate`, dan `db:seed`).
- **Akun SMTP Email** (Gmail Workspace / Mailgun / SMTP cPanel) untuk fallback notifikasi email.
- **Backup otomatis harian** (`mysqldump --single-transaction` + backup folder `writable/uploads/`).

---

## 2. Persiapan di Komputer Lokal Sebelum Upload

1. **Build aset CSS produksi:**
   ```powershell
   npx @tailwindcss/cli -i resources/css/app.css -o public/assets/css/app.css --minify
   ```
2. **Optimasi dependensi PHP (tanpa dev-dependencies):**
   ```powershell
   composer install --no-dev --optimize-autoloader
   ```
3. **File/folder yang TIDAK perlu di-upload ke hosting:**
   - `node_modules/`
   - `tests/`
   - `doc/` dan `doc.zip`
   - `.env` lokal (buat `.env` baru khusus produksi di server)
   - `writable/cache/*`, `writable/logs/*`, `writable/session/*`, `writable/debugbar/*` (kecuali `index.html`)

---

## 3. Langkah Publish di Hosting

### Opsi A — Shared Hosting (cPanel)

#### Langkah 1: Siapkan Database
1. Buka **cPanel → MySQL Databases**.
2. Buat database baru (mis. `usercp_absensi`) dengan collation `utf8mb4_unicode_ci`.
3. Buat user database baru dengan password kuat, lalu berikan hak akses ke database tersebut.
   - *Rekomendasi keamanan (`database.md §5`):* gunakan user migrasi untuk menjalankan `spark migrate`, dan user aplikasi tanpa hak `DROP/ALTER` (serta khusus tabel `audit_logs` hanya `INSERT, SELECT`).

#### Langkah 2: Upload Aplikasi (Struktur Aman)
**Cara terbaik (Document Root ke `public/`):**
1. Upload seluruh isi proyek (kecuali daftar pengecualian di §2) ke folder di luar `public_html`, misalnya `/home/<user>/absensi_app/`.
2. Arahkan **Document Root** domain/subdomain (mis. `absensi.perusahaan.com`) di cPanel → **Domains** langsung ke `/home/<user>/absensi_app/public`.

**Alternatif (jika harus di dalam `public_html` atau subfolder):**
1. Upload ke `public_html/absensi/` (atau `public_html/`).
2. Pastikan file [.htaccess](file:///d:/php85/htdocs/absensi/.htaccess) di root proyek ikut ter-upload agar semua request diteruskan ke `public/` dan akses ke `.env`, `app/`, `writable/`, `vendor/` mengembalikan **403 Forbidden**.

#### Langkah 3: Konfigurasi `.env` Produksi
Salin `.env.example` menjadi `.env` di root proyek, lalu sesuaikan:

```ini
CI_ENVIRONMENT = production

app.baseURL = 'https://absensi.perusahaan.com/'
app.forceGlobalSecureRequests = true
app.appTimezone = 'UTC'
app.displayTimezone = 'Asia/Jakarta'

database.default.hostname = localhost
database.default.database = usercp_absensi
database.default.username = usercp_dbuser
database.default.password = PASSWORD_DATABASE_KUAT
database.default.DBDriver = App\Database\MySQLiUtc
database.default.charset = utf8mb4
database.default.DBCollat = utf8mb4_unicode_ci
database.default.port = 3306

# Diisi otomatis lewat `php spark key:generate`
encryption.key =

session.driver = 'CodeIgniter\Session\Handlers\FileHandler'
# Biarkan session.savePath dikomentari agar memakai default writable/session

# Opsional: SMTP untuk fallback email pengingat approval
# email.protocol = 'smtp'
# email.SMTPHost = 'mail.perusahaan.com'
# email.SMTPUser = 'noreply@perusahaan.com'
# email.SMTPPass = 'PASSWORD_SMTP'
# email.SMTPPort = 465
# email.SMTPCrypto = 'ssl'
# email.fromEmail = 'noreply@perusahaan.com'
# email.fromName = 'Absensi'
```

#### Langkah 4: Generate Key, Migrasi & Seed Produksi
Buka **cPanel → Terminal** (atau SSH), masuk ke folder proyek, lalu jalankan:

```bash
php spark key:generate --force
php spark migrate
php spark db:seed DatabaseSeeder
```

> **PENTING:**
> - **JANGAN** jalankan `DemoSeeder` di produksi (sudah diblokir otomatis bila `CI_ENVIRONMENT = production`).
> - `DatabaseSeeder` akan membuat akun **Owner** pertama (`username: owner`) dengan **password acak sementara** yang tampil sekali di terminal. Catat password tersebut lalu segera login dan ganti passwordnya.
> - Jika hosting **tidak memiliki SSH/Terminal**, jalankan `migrate` + `DatabaseSeeder` di lokal pada DB bersih, export SQL (`mysqldump`), import lewat **phpMyAdmin**, dan buat `encryption.key` lokal (`php spark key:generate --show`) lalu salin ke `.env` hosting.

#### Langkah 5: Izin Folder (Permissions)
Pastikan folder berikut dapat ditulis oleh PHP (`755` atau `775`):
- `writable/` (dan seluruh subfolder: `cache/`, `logs/`, `session/`, `uploads/`)
- `public/assets/uploads/branding/` (untuk upload logo & gambar background)

#### Langkah 6: Aktifkan SSL & Cron Job
1. Aktifkan SSL di **cPanel → SSL/TLS Status → Run AutoSSL** dan aktifkan **Force HTTPS Redirect**.
2. Buka **cPanel → Cron Jobs**, tambahkan jadwal setiap jam:
   ```cron
   0 * * * * /usr/local/bin/php /home/<user>/absensi_app/spark approval:remind >/dev/null 2>&1
   ```
   *(Sesuaikan path biner PHP 8.2+ dari hosting Anda, mis. `/usr/bin/ea-php83`).*

---

### Opsi B — VPS (Ubuntu/Debian + Nginx + PHP-FPM)

Contoh blok server Nginx (`/etc/nginx/sites-available/absensi`):

```nginx
server {
    listen 80;
    server_name absensi.perusahaan.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name absensi.perusahaan.com;

    ssl_certificate     /etc/letsencrypt/live/absensi.perusahaan.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/absensi.perusahaan.com/privkey.pem;

    root /var/www/absensi/public;
    index index.php;

    client_max_body_size 10M;

    location / {
        try_files $uri $uri/ /index.php$is_args$args;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

Jalankan Certbot (`sudo certbot --nginx -d absensi.perusahaan.com`) dan set kepemilikan folder:
```bash
sudo chown -R www-data:www-data /var/www/absensi/writable /var/www/absensi/public/assets/uploads
```

---

## 4. Checklist Verifikasi Pasca-Publish (Go-Live)

- [ ] Akses `https://domain-anda.com/login` tampil normal tanpa error mixed-content.
- [ ] Akses `https://domain-anda.com/.env` mengembalikan **403 / 404** (tidak bisa dibaca publik).
- [ ] Login memakai akun `owner`, wajib diminta ganti password pertama kali, berhasil masuk ke Dashboard.
- [ ] Buat akun Admin, departemen, jabatan, karyawan, dan minimal 1 **Titik Absensi** di menu Titik Absensi.
- [ ] Uji di HP nyata (Android Chrome & iOS Safari): izin **GPS** dan **Kamera** muncul, pendaftaran wajah berhasil, absen masuk/pulang tercatat.
- [ ] **Sebelum Payroll dipakai resmi:** buka menu **Payroll → Parameter Regulasi**, verifikasi tarif BPJS, batas upah JP, PTKP, dan tabel TER bersama konsultan pajak/HR sesuai peraturan terbaru.
- [ ] Jadwalkan backup harian database (`mysqldump --single-transaction`) dan folder `writable/uploads/` ke penyimpanan terpisah.
