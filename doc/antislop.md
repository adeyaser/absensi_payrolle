# antislop.md — Standar Anti-"Slop"

> Tujuan: mencegah output generik, setengah jadi, atau menyesatkan dari agen AI maupun developer. Berlaku untuk **kode, UI, dokumen, dan komunikasi**. Jika ragu, pilih yang **spesifik, terverifikasi, dan sederhana**.

## 1. Definisi Slop
Slop = hasil yang terlihat meyakinkan tetapi: generik, tidak diuji, mengada-ada, berlebihan, atau tidak sesuai konteks produk ini.

## 2. Aturan Kode

### Wajib
- Tulis kode **yang berjalan**, bukan pseudo-code. Jika tidak bisa dijalankan/diuji, katakan terus terang.
- **Tidak ada placeholder terselubung**: dilarang `// TODO implement`, `...`, `lorem ipsum`, `foo/bar`, data palsu di jalur produksi.
- **Tidak mengarang API/library/fungsi.** Cek dokumentasi/versi di `package.json`. Bila tidak yakin, cari atau tanyakan.
- Validasi input di batas sistem (Zod) — server adalah sumber kebenaran, klien hanya UX.
- Tangani error nyata (kamera ditolak, GPS timeout, jaringan putus, 401/403/409/422), bukan hanya `catch (e) { console.log(e) }`.
- Tipe ketat (TypeScript `strict`), tanpa `any` kecuali dikomentari alasannya.
- Uang & pajak: **desimal presisi** (`decimal.js` / `DECIMAL`), tidak boleh `float`.
- Nama jelas dan domain-spesifik: `distanceToLocationMeters`, bukan `calc`, `data2`, `helper`.
- Fungsi pendek, satu tanggung jawab; tidak menyalin-tempel logika (DRY secukupnya, jangan over-abstraksi).
- Tes untuk logika berisiko: geofence, approval routing, BPJS, PPh 21, lembur, saldo cuti.

### Dilarang
- Komentar yang hanya mengulang kode ("// increment i").
- Dependensi baru tanpa alasan (cek ukuran bundle & lisensi).
- Menyuntikkan konstanta regulasi ke kode (harus dari tabel parameter ber-versi).
- Menyimpan rahasia/key di repo atau klien.
- `console.log` data pribadi/biometrik.
- Mengabaikan tes yang gagal dengan `skip` tanpa tiket.
- Mengubah file di luar lingkup tugas "sekalian".

## 3. Aturan Keamanan & Privasi (tidak bisa ditawar)
- Biometrik: simpan **embedding terenkripsi**; jangan kirim foto mentah ke pihak ketiga tanpa persetujuan & DPA.
- Waktu absen dari **server**; jarak dihitung **di server** dari koordinat yang dikirim; tolak bila `accuracy` melebihi batas.
- Setiap endpoint: autentikasi → otorisasi (`permission + scope`) → validasi → aksi → audit.
- Prinsip hak akses minimum; atasan **tidak** melihat gaji bawahan.
- Jangan pernah percaya `role`, `employee_id`, atau `status` dari body request.
- Rate limit pada login, absen, dan reset password.
- Tidak ada mock/bypass autentikasi yang tersisa di build produksi.

## 4. Aturan Domain (kesalahan umum yang harus dihindari)
| Slop | Yang benar |
|---|---|
| Radius 100 m dicek hanya di klien | Dicek di server; klien hanya menampilkan pratinjau |
| Hardcode "BPJS 1%/4%" | Baca dari `bpjs_rates` berdasarkan `effective_from` |
| Pakai TER sepanjang tahun | TER Jan–Nov, **true-up progresif** di Desember/bulan keluar |
| Lupa premi perusahaan sebagai bruto | Premi KES/JKK/JKM perusahaan masuk bruto PPh 21 |
| Approval staf langsung ke Owner | Staf → Atasan → Owner; Atasan → Owner; Owner → auto |
| Atasan menyetujui pengajuannya sendiri | Dilarang oleh aturan & constraint |
| Hapus titik absensi permanen | Soft delete; riwayat tetap valid |
| Cuti dipotong saat submit | Dipotong saat **final approved**, di-restore saat batal |
| Hitung lembur 1× flat | Skema 1,5× lalu 2× (hari kerja) dst., pembagi 173, batas lembur |
| Klaim "sesuai UU" tanpa rujukan | Cantumkan dasar hukum di `legal_basis`, minta verifikasi konsultan |

## 5. Aturan UI/UX
- Tidak ada UI template generik: gradient ungu acak, kartu berlapis tanpa fungsi, emoji berlebihan, ilustrasi stok tanpa makna.
- Setiap layar punya **tujuan tunggal** dan aksi utama yang jelas.
- Gunakan token di `design.md`; **tidak ada warna/ukuran hex mentah** di komponen.
- Copy spesifik dan bernada manusia, bukan "Terjadi kesalahan. Silakan coba lagi."
- Semua state (loading/empty/error/offline) dirancang, bukan hanya happy path.
- Tombol destruktif butuh konfirmasi yang menjelaskan akibat.
- Tidak ada fitur dekoratif (animasi, parallax) yang memperlambat absen.
- Jangan tampilkan angka tanpa format/satuan (Rp, m, hari, jam).

## 6. Aturan Dokumen & Komunikasi Agen
- **Jujur tentang ketidakpastian.** Tandai asumsi: "Asumsi: …". Jangan menyatakan fakta regulasi dengan yakin bila belum diverifikasi.
- Hindari frasa pengisi: "Tentu saja!", "Dalam era digital saat ini…", "Solusi komprehensif dan inovatif", "seamless", "robust" tanpa bukti.
- Jangan klaim "sudah dites/berjalan" jika belum dijalankan. Laporkan hasil nyata (perintah + output ringkas).
- Ringkas dulu, detail kemudian. Jawab pertanyaan yang diajukan.
- Jangan membuat daftar panjang yang tidak ditindaklanjuti; setiap butir harus actionable.
- Tidak mengulang isi PRD di setiap dokumen; **rujuk** (`lihat prd.md §3.2`).
- Gunakan istilah konsisten: "Titik Absensi" (bukan lokasi/outlet/cabang campur-aduk), "Atasan", "Owner", "Staf".

## 7. Checklist Sebelum Menandai Tugas Selesai

**Kode**
- [ ] Berjalan lokal; `typecheck`, `lint`, `test` hijau.
- [ ] Tidak ada TODO/placeholder/data palsu.
- [ ] Validasi + otorisasi + audit ada di endpoint baru.
- [ ] Migrasi DB reversible; indeks sesuai query.
- [ ] Tes batas: tepat 100 m, 100,1 m, akurasi GPS buruk, double check-in, approval oleh diri sendiri, bulan Desember PPh, gaji di atas cap BPJS.

**UI**
- [ ] Mobile 360 px & desktop; dark mode; kontras lolos.
- [ ] State loading/empty/error/offline ada.
- [ ] Copy sesuai `design.md §7`.

**Dokumen**
- [ ] Asumsi & sumber regulasi ditandai.
- [ ] Tidak ada duplikasi dengan dokumen lain.

## 8. Contoh Slop vs Non-Slop

**Pesan error**
- ❌ "Terjadi kesalahan."
- ✅ "Anda 238 m dari Kantor Pusat. Dekati titik absen (maks. 100 m) lalu coba lagi."

**Kode geofence**
- ❌ `if (distance < 100) ok()` (hardcode, di klien, tanpa akurasi)
- ✅ Server: `dist <= location.radius_m && accuracy <= settings.maxAccuracy`, simpan `distance_m`, `accuracy`, `flags` ke tabel `attendances`.

**Laporan agen**
- ❌ "Semua fitur selesai dan teruji dengan sempurna."
- ✅ "Endpoint absen selesai; tes geofence (6 kasus) lulus. Belum diuji: liveness di iOS Safari — perlu perangkat fisik."

## 9. Penegakan
- PR template memuat checklist §7.
- CI: lint, typecheck, test, `grep` larangan (`TODO`, `console.log(`, `lorem`, `any`) pada jalur produksi.
- Review wajib untuk perubahan di: payroll, ACL, geofence, face matching.
