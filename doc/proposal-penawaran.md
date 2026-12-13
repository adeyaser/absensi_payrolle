# Proposal Penawaran Implementasi Sistem Absensi & Payroll PWA

**Kepada Yth.**
Pimpinan / Manajemen `[Nama Perusahaan Klien]`
Di Tempat

**Perihal:** Penawaran Implementasi Sistem Absensi Wajah, Geofence, Cuti/Lembur, dan Payroll Terintegrasi
**Tanggal:** 13 Desember 2026
**Nomor:** `[001/PROP-ABS/XII/2026]`

---

## 1. Ringkasan Eksekutif

Pengelolaan kehadiran manual (kertas, rekap spreadsheet, atau mesin fingerprint statis) sering menimbulkan selisih jam kerja, titip absen, proses pengajuan cuti/lembur yang lambat, serta risiko kesalahan hitung BPJS dan PPh 21 saat penggajian.

Kami menawarkan solusi **Aplikasi Absensi & Payroll berbasis Web PWA** (dapat dibuka dan dipasang langsung di **iPhone, Android, maupun Desktop** tanpa biaya instalasi Play Store/App Store) yang ringan, aman, dan dirancang khusus mengikuti regulasi ketenagakerjaan serta perpajakan Indonesia.

---

## 2. Permasalahan yang Diselesaikan

| Tantangan Operasional | Solusi dalam Sistem |
|---|---|
| Titip absen & absen di luar lokasi kerja | **Verifikasi Wajah + Liveness** (kedip/gerak kepala acak) & **Geofence Multi-Titik Dinamis** divalidasi di server |
| Lokasi proyek / cabang berpindah-pindah | Admin bebas tambah/ubah/arsipkan **Titik Absensi** lewat peta interaktif (radius 20–500 m, masa berlaku proyek) |
| Persetujuan cuti/lembur lewat chat tidak terarsip | **Workflow Approval Bertingkat** (`Staf → Atasan → Owner`), delegasi, kalender tim, dan pengingat otomatis > 24 jam |
| Perhitungan gaji, BPJS, PPh 21, lembur & THR rawan salah | **Payroll Engine Presisi Desimal (BCMath)** dengan parameter BPJS/PTKP/TER/Pasal 17 ber-versi, **Simulasi Gaji**, dan **Slip PDF A4** |
| Data sensitif (gaji, NIK, rekening, biometrik) rawan bocor | **Hak Akses 4 Role** (Atasan tidak melihat gaji bawahan), enkripsi AES-256-CTR+HMAC, consent **UU PDP**, dan **Audit Log** |

---

## 3. Ruang Lingkup Fitur yang Diserahkan

1. **Modul Identitas, Hak Akses (4 Role) & Perangkat:**
   - Peran **Staf, Atasan, Admin, Owner** dengan matriks hak akses ketat (88 skenario akses teruji otomatis).
   - Login Argon2id, proteksi lockout brute-force, ganti password wajib, *device binding*, dan Audit Log.
2. **Modul Master Data & Karyawan:**
   - Master Karyawan (hierarki atasan anti-siklus, import CSV massal, enkripsi NIK & rekening), Departemen, Jabatan, Hari Libur/Cuti Bersama, Shift & Hari Kerja, serta Jenis Cuti/Izin.
3. **Modul Titik Absensi Dinamis & Absensi Wajah:**
   - Peta interaktif (Leaflet/OpenStreetMap), radius dinamis 20–500 m, penugasan per karyawan/departemen/semua.
   - Pendaftaran wajah 3 sudut (persetujuan UU PDP), deteksi liveness, anti-duplikat absen, deteksi anomali, antrean verifikasi dengan foto bukti privat, dan **antrean offline PWA**.
4. **Modul Cuti, Izin, Sakit, Lembur & Koreksi Absensi:**
   - Approval bertingkat, larangan *self-approval*, hitung hari kerja otomatis (tanpa akhir pekan & tanggal merah), potong/restore saldo cuti idempoten, delegasi persetujuan, kalender tim, notifikasi in-app, & pengingat > 24 jam.
5. **Modul Payroll, Simulasi & Slip Gaji:**
   - BPJS Kesehatan & Ketenagakerjaan (JHT, JP, JKK, JKM + batas upah), PPh 21 **TER Jan–Nov** & **True-Up Progresif Desember** (`GROSS`, `NET`, `GROSS_UP`).
   - Pengaturan fleksibel: tunjangan/potongan kustom, prorata masuk/keluar, pembagi hari kerja otomatis/tetap, lembur 3 mode (**PP 35/2021**, **Tarif/Jam**, **Nominal Langsung/Hari**), **THR** (1 bulan, prorata, manual), serta toggle potongan **Alpa**, **Terlambat**, dan **Izin**.
   - **Simulasi Gaji** terhubung ke data karyawan, **Slip Gaji PDF A4** (dengan detail rekening tujuan transfer & rincian BPJS/PPh 21), **Export CSV Rekap**, & **CSV Transfer Bank**.
6. **Kustomisasi Identitas Perusahaan (White-Label):**
   - Nama sistem, tagline, logo perusahaan, warna aksen tema, warna/gambar latar belakang, jenis & warna font, serta tampilan responsif bergaya iOS (terang & gelap).

---

## 4. Kualitas & Bukti Pengujian

Sistem telah melalui pengujian otomatis **White-Box & Black-Box** (selengkapnya pada `doc/testing.md`):
- **39 skenario PHPUnit (313 assertion) — 100% LULUS**, mencakup geofence boundary, matriks ACL 88 kombinasi, approval 2 tahap, dan golden tests payroll.
- Seluruh file sensitif (`.env`, source code, foto bukti) terproteksi dari akses publik (**403 Forbidden**).

---

## 5. Rencana Implementasi (Estimasi 2 Minggu Go-Live)

> Karena aplikasi inti (Fase 0–4) telah selesai dibangun dan teruji, implementasi di sisi klien berfokus pada deployment, migrasi data, UAT, dan pelatihan:

| Tahap | Durasi | Aktivitas Utama |
|---|---|---|
| **1. Setup Server & Branding** | Hari 1–2 | Setup hosting/VPS HTTPS, instalasi DB, konfigurasi logo, nama, warna tema, shift, & hari kerja |
| **2. Migrasi Data & Parameter** | Hari 3–5 | Import CSV karyawan, setup Titik Absensi, input komponen gaji, verifikasi parameter BPJS/PPh 21 bersama HR/konsultan pajak klien |
| **3. UAT & Uji Lapangan** | Hari 6–8 | Uji coba absen GPS & wajah di HP fisik (Android & iOS), uji approval 2 tahap, dan uji hitung payroll paralel |
| **4. Pelatihan & Go-Live** | Hari 9–10 | Pelatihan 4 role (berdasarkan `doc/user-guide.md`), serah terima akun Owner, dan pendampingan go-live |

---

## 6. Opsi Paket & Investasi *(Asumsi — Sesuaikan Sebelum Dikirim)*

| Paket | Cakupan | Estimasi Investasi |
|---|---|---|
| **Paket Standard (On-Premise / Hosting Klien)** | Lisensi aplikasi penuh (Fase 0–4), deployment di hosting/VPS klien, setup branding, migrasi awal (≤ 100 karyawan), pelatihan 1 sesi, garansi bug 3 bulan | **`Rp [Isi Nominal]`** *(sekali bayar)* |
| **Paket Managed (Termasuk Hosting & Maintenance)** | Semua fitur Standard + VPS/Cloud HTTPS + backup harian otomatis + pembaruan regulasi BPJS/PPh tahunan + dukungan prioritas | **`Rp [Isi Nominal] / bulan`** atau **`Rp [Isi Nominal] / tahun`** |

### Tambahan Opsional (Di Luar Paket Dasar)
- Layanan server pencocokan wajah berbasis **InsightFace/ArcFace (Python FastAPI)** untuk akurasi enterprise tinggi.
- Integrasi e-Bupot DJP / transfer payroll bank otomatis (API).

---

## 7. Syarat & Ketentuan Singkat

1. **Infrastruktur:** Domain & SSL/HTTPS aktif wajib tersedia agar fitur kamera & GPS berjalan optimal di perangkat mobile (lihat `note.md`).
2. **Disclaimer Regulasi:** Parameter BPJS, batas upah JP, PTKP, dan TER yang disediakan bersifat dapat dikonfigurasi; verifikasi akhir terhadap peraturan terbaru menjadi tanggung jawab HR/konsultan pajak perusahaan sebelum payroll resmi dijalankan.
3. **Pembayaran *(contoh)*:** 50% DP saat persetujuan proposal, 50% pelunasan setelah UAT & serah terima aplikasi.
4. **Masa Berlaku Penawaran:** 30 hari kalender sejak tanggal proposal ini diterbitkan.

---

Hormat kami,

**`[Nama Anda / Nama Perusahaan Penyedia]`**
`[Jabatan · Nomor Telepon · Email]`
