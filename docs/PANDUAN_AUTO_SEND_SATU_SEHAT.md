# Panduan Auto-Send SATUSEHAT

Dokumen ini menjelaskan cara kerja pengiriman otomatis data kunjungan ke SATUSEHAT
pada modul **Satu Sehat** mLITE RSGM.

## Ringkasan

Auto-send dijalankan oleh cron (`cron_satusehat.php`) yang memindai kunjungan dalam
rentang *lookback* lalu memanggil endpoint internal `/satu-sehat/...` untuk setiap
resource yang sudah siap. Pengiriman tidak dilakukan langsung di dalam proses cron
karena method pengiriman memakai `exit()`; cron memanggilnya lewat HTTP GET.

## Prasyarat

1. Mapping Satu Sehat sudah lengkap:
   - Mapping Praktisi (dokter)
   - Mapping Lokasi (organisasi + lokasi per unit/poli)
   - Mapping Obat (KFA), Mapping Lab (LOINC), Mapping Radiologi
2. Kunjungan sudah **closing/billing** dan tidak berstatus `Batal`:
   - Rawat Jalan: `mlite_billing.tgl_billing` atau `pemeriksaan_ralan.tgl_perawatan`.
   - Rawat Inap: `kamar_inap.tgl_keluar`.
   - Kunjungan dengan `reg_periksa.stts = 'Batal'` otomatis dilewati.
3. Pasien memiliki **diagnosa utama (prioritas 1)**.
4. Pengaturan **Base URL Aplikasi** diisi (mis. `http://localhost/mlite-rsgm`).

## Mengaktifkan

Buka menu **Satu Sehat -> Pengaturan**, lalu isi:

| Setting          | Arti                                                        | Default |
|------------------|-------------------------------------------------------------|---------|
| Auto-Send        | Aktif/Nonaktif                                              | Nonaktif|
| Interval Cron    | Interval penjadwalan dalam menit (dipakai saat memasang cron)| 15      |
| Lookback (hari)  | Kunjungan berapa hari terakhir yang diperiksa ulang         | 7       |
| Base URL Aplikasi| URL aplikasi untuk dipanggil cron CLI                       | kosong  |

## Deployment ke Server

### 1. Backup

```bash
mysqldump -u USER -p NAMADB > backup-sebelum-satusehat.sql
tar -czf backup-mlite-rsgm.tar.gz /path/ke/mlite-rsgm
```

### 2. Upload file

- `plugins/satu_sehat/Admin.php`
- `plugins/satu_sehat/Site.php`
- `plugins/satu_sehat/Info.php`
- `plugins/satu_sehat/view/admin/settings.html`
- `plugins/satu_sehat/view/admin/monitoring.auto.send.html`
- `systems/upgrade.php`
- `cron_satusehat.php`
- `run_satusehat_sync.bat` (khusus Windows)
- `docs/PANDUAN_AUTO_SEND_SATU_SEHAT.md`

### 3. Database

- Jalankan halaman upgrade mLITE, atau buka menu **Monitoring Auto-Send** sekali
  agar tabel `mlite_satu_sehat_auto_log` dibuat otomatis.
- Jika user DB tidak punya izin `CREATE TABLE`, buat tabel manual dari
  `mlite_db.sql` bagian `mlite_satu_sehat_auto_log`.
- Pastikan setting `auto_send`, `auto_interval`, `auto_lookback`, dan
  `auto_baseurl` sudah ada di `mlite_settings`.

### 4. Konfigurasi

- Isi **Base URL Aplikasi** dengan URL final server, HTTPS, tanpa redirect dan
  tanpa slash di akhir, mis. `https://rsgm.example.com`.
- Set **Auto-Send = Nonaktif**, **Interval = 15**, **Lookback = 7**.
- Hapus cache token/pasien, lalu simpan ulang Pengaturan:

```sql
DELETE FROM mlite_settings
WHERE module = 'satu_sehat'
  AND (field IN ('token', 'token_expire') OR field LIKE 'patient:%');
```

### 5. Permission & jaringan

```bash
chown -R www-data:www-data /path/ke/mlite-rsgm/tmp
chmod 775 /path/ke/mlite-rsgm/tmp
```

- User cron harus bisa menulis `tmp/satusehat_auto.lock`,
  `tmp/satusehat_auto.offset`, dan `tmp/satusehat_auto.log`.
- Server harus bisa HTTPS keluar ke `api-satusehat.kemkes.go.id`.
- Zona waktu server/PHP benar (RSGM: `Asia/Makassar`).

### 6. Uji CLI

```bash
cd /path/ke/mlite-rsgm
/usr/bin/php cron_satusehat.php --force --dry-run --max=1
/usr/bin/php cron_satusehat.php --force --max=1
```

Pilih kunjungan yang pasiennya sudah terdaftar di SATUSEHAT. Periksa hasil di
halaman **Monitoring Auto-Send** dan **Data Response** sebelum melanjutkan.

### 7. Aktifkan

- Set **Auto-Send = Aktif** setelah uji satu kunjungan berhasil.
- Pasang cron/task scheduler tanpa `--force`.
- Tunggu satu jadwal, lalu pastikan muncul run baru berstatus sukses/gagal di
  halaman Monitoring.

### Rollback

- Set **Auto-Send = Nonaktif**.
- Nonaktifkan cron/task scheduler.
- Jika perlu, restore database dan file dari backup.

## Menjalankan Cron

### Windows (Task Scheduler)

- **Program/script**: `C:\path\php\php.exe`
- **Add arguments**: `"D:\path\mlite-rsgm\cron_satusehat.php"`
- **Start in**: `D:\path\mlite-rsgm`
- **Trigger**: Daily, repeat every 15 minutes, indefinitely.
- Centang **Run whether user is logged on or not**.
- Jangan tambahkan `--force` pada jadwal rutin.
- Alternatif: jalankan `run_satusehat_sync.bat` setelah menyesuaikan path PHP
  dan path aplikasi di dalamnya.

### Linux (crontab / SLEMP Panel)

Jika memakai **SLEMP Panel**:
- Buka menu **Cron** di SLEMP Panel, pilih **Type of Task: Shell Script**.
- Gunakan path PHP absolut sesuai versi PHP situs (mis. `/www/server/php/81/bin/php` atau cek di terminal `which php` / `ls /www/server/php/`) dan path webroot (umumnya `/www/wwwroot/domain-anda/`):

```bash
/www/server/php/81/bin/php /www/wwwroot/domain-anda/cron_satusehat.php >> /www/wwwroot/domain-anda/tmp/satusehat_auto.log 2>&1
```

- Jadwalkan **Every N Minutes -> 15 Minutes** (atau sesuai kebutuhan).
- Pastikan folder `/www/wwwroot/domain-anda/tmp/` memiliki izin tulis (`chown -R www:www tmp && chmod 775 tmp`).
- Jika tombol **Kirim Sekarang (5)** di web monitoring menampilkan pesan tidak bisa menjalankan latar belakang, itu normal pada konfigurasi bawaan SLEMP yang menonaktifkan `exec` di `disable_functions` PHP-FPM; Cron Job SLEMP tetap berjalan normal tanpa perlu membuka `exec`.

Jika memakai `crontab` manual Linux:

```cron
# Jika cron mendukung CRON_TZ; jika tidak, set timezone server ke Asia/Makassar.
CRON_TZ=Asia/Makassar
*/15 * * * * www-data /usr/bin/php /var/www/mlite-rsgm/cron_satusehat.php >> /var/www/mlite-rsgm/tmp/satusehat_auto.log 2>&1
```

Sesuaikan user (`www` di SLEMP / `www-data` di Debian-Ubuntu), path PHP, dan path aplikasi. Pasang logrotate agar `tmp/satusehat_auto.log` tidak tumbuh tanpa batas.

### Opsi CLI

```bash
php cron_satusehat.php              # kirim jika auto_send = 1
php cron_satusehat.php --force      # paksa walau auto_send = 0
php cron_satusehat.php --dry-run    # tampilkan rencana, tidak kirim
php cron_satusehat.php --max=50     # batasi 50 kunjungan
php cron_satusehat.php --lookback=30 # override lookback (hari) khusus satu kali jalan
php cron_satusehat.php --trigger=manual # label pemicu pada log monitoring
```

Cron memakai lock file `tmp/satusehat_auto.lock` agar tidak ada dua proses
berjalan bersamaan (mencegah pengiriman ganda). Kandidat diurutkan dari
kunjungan terbaru (`tgl_registrasi DESC, no_rawat DESC`). Jika jumlah kandidat
dalam lookback lebih banyak dari `--max`, cron memakai offset bergilir di
`tmp/satusehat_auto.offset` (otomatis reset ke `0` saat mencapai akhir daftar).
Dry-run tidak mengubah offset.

## Monitoring

Buka menu **Satu Sehat -> Monitoring Auto-Send**. Halaman ini menjadi pusat kendali
dari awal setup sampai pemantauan rutin:

- **Checklist Alur Setup 5 Tahap & Banner Langkah Berikutnya**: menunjukkan status
  langsung (Kredensial & Mapping, Base URL, Izin `tmp/` & Antrean, Uji Pengiriman,
  dan Cron Otomatis SLEMP).
- **Pusat Kontrol & Live Runner (AJAX)**:
  - **1. Tes Koneksi & Token**: menguji loopback internal (`/satu-sehat/ping`) dan
    autentikasi OAuth SATUSEHAT tanpa memengaruhi data pasien.
  - **2. Cek Antrean & Blocker (Dry-Run)**: menampilkan kunjungan kandidat,
    status kesiapan, alasan tertahan, dan daftar resource yang siap dikirim.
  - **3. Uji Kirim 1 Kunjungan** & **4. Kirim Batch Live (5)**: mengirim langsung
    langkah demi langkah lewat browser dengan progress bar dan live log tanpa
    membutuhkan `exec()` PHP-FPM (ideal untuk SLEMP Panel).
  - **Reset Offset ke 0** & **Lihat Log Cron (`tmp/satusehat_auto.log`)**.
- **Kotak Perintah Cron SLEMP Siap Salin** (mengisi path PHP & webroot server Anda otomatis).
- **Status Cron Otomatis Terpisah**: membedakan jadwal Cron otomatis (`Cron`)
  dari tes manual browser (`Web Live`) atau terminal (`Manual`).
- **Ringkasan Run Terakhir, Daftar Kunjungan, Kegagalan Terakhir, dan Riwayat 20 Eksekusi**.

Setiap eksekusi dicatat ke tabel `mlite_satu_sehat_auto_log`. Detail ID SATUSEHAT per
resource tetap dapat dilihat di halaman **Data Response**.

## Perilaku per Modul

- **Urutan & Dependensi**:
  - `Encounter` menjadi gerbang utama; bila `Encounter` gagal atau masih terblokir (mis. NIK/IHS pasien, praktisi, atau lokasi belum terpetakan), seluruh resource turunannya pada kunjungan tersebut tidak dikirim.
  - `Condition` menjadi prasyarat `ClinicalImpression`.
- **TTV & Prosedur**: dikirim bila isian tersedia.
- **Resume Medis (Composition)**: dikirim setelah Encounter ada dan belum punya ID.
- **Gizi (Diet)**: dikirim bila instruksi diet tersedia.
- **Apotek**:
  - `MedicationRequest` dikirim lebih dulu (untuk obat yang sudah termapping KFA).
  - `MedicationDispense` dan `MedicationStatement` **hanya** dikirim setelah `MedicationRequest` berhasil/ada **dan** `resep_obat.tgl_penyerahan` terisi (`whenHandedOver` memakai tanggal/jam penyerahan).
- **Laboratorium**: `ServiceRequest` -> `Specimen` -> `Observation` dan `DiagnosticReport` (menunggu `tgl_hasil` dan nilai hasil terisi).
- **Radiologi**: `ServiceRequest` lebih dulu; `Specimen` (bila kode sampel tersedia) dan `ImagingStudy` (jika DICOM belum tersedia di Orthanc akan berstatus `pending_image` / menunggu, tidak dihitung sebagai error); `Observation` dan `DiagnosticReport` menunggu `tgl_hasil` dan isi hasil radiologi.
- **Odontogram / OHIS**: dikirim bila data pemeriksaan gigi/odontogram atau OHIS tersedia.

Karena hasil lab, hasil radiologi, dan penyerahan obat bisa datang setelah pasien
pulang, cron memeriksa ulang kunjungan dalam rentang *lookback*. Endpoint bersifat
idempoten sehingga resource yang sudah terkirim akan dilewati.

## Troubleshooting

- **"Base URL aplikasi belum diatur"**: isi Base URL di Pengaturan.
- **"Proses lain sedang berjalan"**: proses cron sebelumnya masih berjalan; tunggu.
- **`Wrong reference ID format: Patient/`**: pasien belum terdaftar/tersinkron di
  SATUSEHAT (NIK tidak ditemukan). Sinkronkan data pasien terlebih dahulu.
- **Banyak `FAIL`**: cek koneksi, token SATUSEHAT, dan mapping yang belum lengkap.
- **Kunjungan tidak diproses**: pastikan sudah closing/billing dan diagnosa utama ada.
- **Monitoring kosong**: jalankan cron sekali dengan `--force` (mis.
  `php cron_satusehat.php --force --dry-run --max=5`), lalu muat ulang halaman.
  Pastikan tabel `mlite_satu_sehat_auto_log` sudah dibuat.
- **Web Live Runner gagal**: gunakan tombol **1. Tes Koneksi & Token** di Monitoring
  Auto-Send untuk mengecek apakah Base URL me-redirect atau Auth SATUSEHAT gagal.
- **Tombol CLI background (`postRunAutoSend`) diblokir**: panel seperti SLEMP memang
  menonaktifkan `exec()` di PHP-FPM. Gunakan tombol **3. Uji Kirim 1 Kunjungan** /
  **4. Kirim Batch Live (5)** di halaman Monitoring atau pasang Cron Shell Script di SLEMP.
- Gunakan `--dry-run` untuk melihat rencana pengiriman tanpa mengubah data.
