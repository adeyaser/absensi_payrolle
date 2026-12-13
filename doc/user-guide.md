# Panduan Pengguna (User Guide) — Aplikasi Absensi & Payroll

Panduan singkat dan praktis untuk seluruh peran (**Staf**, **Atasan**, **Admin**, dan **Owner**).

---

## 1. Memulai & Instalasi di HP (PWA)

### Login Pertama Kali
1. Buka alamat aplikasi (mis. `https://absensi.perusahaan.com/login`).
2. Masukkan **Username / Email** dan **Password sementara** dari Admin.
3. Anda akan langsung diarahkan ke halaman **Ganti Password** (minimal 8 karakter, mengandung huruf dan angka).
4. Perangkat pertama yang dipakai login otomatis disetujui (*device binding*). Jika Anda login dari HP baru, perangkat baru berstatus *Menunggu* sampai disetujui Admin.

### Pasang ke Layar Utama HP (Seperti Aplikasi Native)
- **iPhone (Safari):** buka aplikasi di Safari → ketuk ikon **Share** (kotak dengan panah ke atas) → pilih **Add to Home Screen (Tambah ke Layar Utama)** → **Add**.
- **Android (Chrome):** buka aplikasi di Chrome → ketuk menu titik tiga `⋮` → pilih **Install app / Tambahkan ke Layar Utama**.

---

## 2. Panduan untuk Staf

### A. Pendaftaran Wajah (Cukup 1 Kali)
1. Buka menu **Lainnya → Daftar Wajah**.
2. Baca dan centang **Persetujuan Pemrosesan Data Biometrik (UU PDP)**.
3. Klik **Aktifkan Kamera** dan pilih **Izinkan (Allow)** saat browser meminta izin kamera.
4. Ambil **3 sampel sudut wajah**: Hadap Depan → Sedikit Kiri → Sedikit Kanan.
5. Klik **Simpan Pendaftaran Wajah**.
   - *Hak privasi:* Anda dapat menghapus data wajah kapan saja lewat tombol **Hapus Data Wajah**.

### B. Cara Absen Masuk & Pulang
1. Buka tab **Absen** di bilah bawah.
2. **Langkah 1 — Lokasi GPS:** tunggu hingga status menunjukkan *"Anda di dalam area [Nama Titik]"*. Jika akurasi rendah, klik **Perbarui GPS** di area terbuka.
3. **Langkah 2 — Verifikasi Wajah & Liveness:** ikuti instruksi tantangan singkat (*kedipkan mata* / *tengok kiri* / *tengok kanan*) hingga muncul *"Liveness terverifikasi ✓"*.
4. **Langkah 3 — Kirim:** tekan **Catat Absen Masuk** (atau **Catat Absen Pulang**).
   - *Mode Offline:* jika sinyal internet terputus, absen tetap tersimpan di antrean lokal HP dan akan dikirim otomatis saat koneksi kembali (status *Perlu Review* untuk diverifikasi Atasan/Admin).
   - *Gagal wajah 3×:* pada percobaan ke-3, absen tetap diterima beserta foto bukti untuk diverifikasi manual.

### C. Pengajuan Cuti, Izin, Sakit, Lembur & Koreksi Absensi
1. Buka tab **Pengajuan → Buat Pengajuan**.
2. Lihat kotak **Jalur Persetujuan Anda** di bagian atas (Staf → Atasan → Owner).
3. Pilih **Jenis Pengajuan** (`Cuti`, `Izin`, `Sakit`, `Lembur`, atau `Koreksi Absensi`), isi tanggal/jam, alasan, dan unggah lampiran bukti (wajib untuk *Sakit* & *Melahirkan*, maks. 3 MB JPG/PNG/PDF).
4. Klik **Kirim Pengajuan** (atau **Simpan Draft**).
5. Pantau status & catatan persetujuan pada halaman detail. Jika berstatus **Perlu Revisi**, perbaiki isian lalu klik **Ajukan Ulang**. Anda juga bisa membatalkan pengajuan (saldo cuti otomatis kembali bila cuti yang sudah disetujui dibatalkan).

### D. Melihat & Mencetak Slip Gaji
1. Buka menu **Lainnya → Slip Gaji**.
2. Slip yang sudah berstatus **Final / Dibayar** akan tampil di daftar.
3. Klik **Lihat** untuk rincian, atau **Cetak / Simpan PDF** untuk mengunduh slip A4 lengkap dengan tujuan transfer bank serta rincian BPJS & PPh 21.

---

## 3. Panduan untuk Atasan

Selain seluruh fitur Staf di atas, Atasan memiliki akses lingkup **Tim (`TEAM`)**:
- **Verifikasi Absensi (`Lainnya → Verifikasi Absen`):** tinjau absensi bawahan berstatus *Perlu Review* (foto bukti, jarak GPS, skor wajah, dan flag anomali), lalu pilih **Setujui** atau **Tolak** dengan catatan.
- **Persetujuan Pengajuan (`Lainnya → Persetujuan`):**
  - Tab **Menunggu Saya** menampilkan pengajuan cuti/izin/lembur/koreksi bawahan pada Tahap 1.
  - Pilih **Setujui** (lanjut ke Owner), **Revisi** (wajib isi catatan), atau **Tolak** (wajib isi catatan).
  - Klik **Kalender Tim** untuk melihat jadwal cuti/izin tim per bulan.
  - Klik **Delegasi** bila Anda sedang cuti agar wewenang persetujuan sementara dialihkan ke rekan yang ditunjuk.
- **Riwayat & Karyawan Tim:** melihat kehadiran dan profil dasar bawahan (tanpa informasi gaji/rekening).

---

## 4. Panduan untuk Admin (HR / Payroll)

1. **Master Data (`Manajemen → Master Data`):** kelola Departemen, Jabatan, Hari Libur Nasional/Cuti Bersama, dan Jenis Cuti/Izin.
2. **Master Karyawan (`Manajemen → Karyawan`):** tambah/ubah karyawan (termasuk Atasan Langsung, PTKP, NPWP, BPJS, kelas JKK, skema pajak, & nomor rekening terenkripsi) atau **Import CSV** massal.
3. **Titik Absensi (`Manajemen → Titik Absensi`):** tambah/ubah titik lewat peta interaktif (cari alamat, geser pin, *Lokasi Saya*, slider radius 20–500 m, masa berlaku proyek, dan penugasan Semua / Departemen / Karyawan tertentu).
4. **Pengaturan Sistem (`Manajemen → Pengaturan`):**
   - Atur **Nama Aplikasi, Tagline, Logo, Warna Tema, Warna/Gambar Background, Jenis & Warna Font, dan Mode Terang/Gelap**.
   - Atur **Batas Akurasi GPS Maksimal** (`50 m` disarankan untuk produksi).
   - Atur **Shift (Jam Masuk, Jam Pulang, Toleransi Terlambat)** dan **Hari Kerja Aktif** (Senin–Jumat atau Senin–Sabtu).
5. **Payroll (`Operasional → Payroll`):**
   - **Gaji Karyawan:** kelola daftar tunjangan/potongan (`Tetap/Bulan` atau `Per Hari Hadir`, kena PPh/BPJS) dan nominal gaji tiap karyawan (Admin tidak dapat mengubah gajinya sendiri).
   - **Parameter Regulasi:** sesuaikan tarif BPJS, PTKP, Lapisan Pasal 17, pembagi hari kerja tetap/otomatis, aturan lembur (PP 35/2021, Tarif/Jam, atau Nominal Langsung/Hari), serta toggle potongan **Alpa**, **Terlambat**, dan **Izin**.
   - **Simulasi Gaji:** pilih karyawan untuk menguji skenario gaji `NET`/`GROSS`/`GROSS_UP`, prorata, lembur, atau THR dan cetak slip simulasi PDF tanpa mengubah database.
   - **Proses Periode:** buat periode → cek checklist validasi → pilih opsi **THR** jika ada → **Hitung Payroll** → **Ajukan Review** ke Owner → setelah `FINAL`, unduh **Export Rekap CSV** & **CSV Transfer Bank** lalu tandai **Sudah Dibayar**.
6. **Perangkat & Audit Log:** setujui/cabut perangkat baru karyawan dan pantau catatan aktivitas di **Audit Log**.

---

## 5. Panduan untuk Owner

- **Persetujuan Tahap Akhir (`Operasional → Persetujuan`):** menyetujui/menolak pengajuan dari Staf (setelah Atasan) dan dari Atasan langsung.
- **Finalisasi Payroll (`Operasional → Payroll`):** meninjau hasil perhitungan Admin, klik **Setujui (Owner)** lalu **Finalisasi & Kunci** agar slip gaji terkunci permanen dan tampil ke karyawan. Jika perlu koreksi pasca-final, Owner dapat menggunakan **Buka Ulang (Owner)** dengan mengisi alasan wajib (tercatat di Audit Log).
- **Pengawasan Penuh:** akses baca penuh seluruh karyawan, titik absensi, laporan/riwayat, dan Audit Log.

---

## 6. Pemecahan Masalah Umum (FAQ)

| Masalah | Penyebab & Solusi |
|---|---|
| *"Akurasi GPS ±200 m terlalu rendah"* | Akses dari PC/laptop (tanpa chip GPS) atau HP di dalam gedung tertutup. Gunakan HP di area terbuka dengan *Location Accuracy* aktif. Untuk uji coba di laptop, Admin dapat menaikkan batas sementara di **Pengaturan → Parameter GPS**. |
| *"Kamera tidak dapat diakses"* | Izin kamera diblokir browser, kamera dipakai aplikasi lain, atau alamat web belum memakai **HTTPS**. Izinkan kamera di bilah alamat browser dan pastikan akses lewat `https://`. |
| *Slip gaji belum muncul di akun Staf* | Periode payroll masih `DRAFT`/`REVIEW`. Slip baru tampil ke Staf setelah difinalisasi (`FINAL` / `PAID`) oleh Owner. |
| *Tampilan lama masih muncul setelah update* | Lakukan hard refresh (`Ctrl + Shift + R` di desktop atau tutup-buka ulang aplikasi PWA di HP). |
