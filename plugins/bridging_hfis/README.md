# Plugin Bridging HFIS

Dokumentasi singkat penggunaan modul **Bridging HFIS** di mLITE.

## Akses Modul

- Masuk ke panel admin mLITE.
- Buka menu **Bridging HFIS**.
- Pilih submenu sesuai kebutuhan:
  - Manage
    - Bridging Update HFIS
    - Bridging Lihat HFIS
    - Jadwal Dokter

## Panduan Pengguna (Petugas)

Petugas yang mengelola jadwal dokter menggunakan sub-modul berikut:

1. **Bridging Update HFIS**
   - Buka **Bridging HFIS → Manage → Bridging Update HFIS**.
   - Pilih **Dokter** dan **Poliklinik**. Sistem otomatis menarik jadwal resmi dari server BPJS HFIS dan **menyamakan database SIMRS** dengan jadwal BPJS (BPJS adalah patokan utama).
   - **Membuka halaman tidak mengirim/menutup apa pun di BPJS.** Yang berubah otomatis hanya database SIMRS, dan hanya jika jadwal BPJS terbaca lengkap, tidak ada hari libur/tidak terbaca, dokter tidak cuti hari ini, serta dokter sudah punya jadwal di SIMRS. Perilaku ini dapat dimatikan lewat centang **Sinkron otomatis SIMRS** di langkah 1 (halaman lalu hanya membaca). Dokter yang belum punya jadwal sama sekali di SIMRS tidak dibuat otomatis; gunakan tombol **Tarik BPJS → Samakan SIMRS** bila memang ingin mendaftarkan.
   - Panel **Kesiapan Jadwal** menampilkan ringkasan sebelum kirim: status baca BPJS, jumlah sesi BPJS vs SIMRS, total kuota BPJS vs SIMRS, hari libur/tidak terbaca, dan apakah pengiriman **Diizinkan** atau **Diblokir** (beserta alasannya). Jika kuota SIMRS lebih besar dari BPJS, panel memberi peringatan merah.
   - Halaman menampilkan perbedaan jadwal SIMRS vs BPJS serta detail respons BPJS per tanggal (kode `200`, `201`, atau error).
   - Centang hari yang akan dibuka/diperbarui, lalu atur jam buka, jam tutup, dan kuota.
   - Klik **Update**. Sistem membaca ulang jadwal BPJS lalu **menggabungkan**: hanya menambah/memperbarui, dan **tidak menutup** hari yang sudah ada di server BPJS.
   - Panel **Status Jadwal Semua Dokter** memeriksa seluruh dokter yang punya jadwal SIMRS pada poli terpilih tanpa harus memilih satu per satu. Tombol **Periksa Semua Dokter** menampilkan status tiap dokter; tombol **Samakan yang Aman** hanya menyamakan dokter yang jadwal BPJS-nya terbaca lengkap (tanpa hari libur). Dokter yang gagal dibaca, ada hari libur, atau **cuti hari ini** selalu **ditahan** dan tidak diubah otomatis.
   - Untuk cuti/libur pada tanggal tertentu, gunakan portal HFIS atau menu **Kelola Cuti Dokter**. Halaman ini tidak menutup hari secara otomatis.
   - **Kelola Cuti Dokter** mencatat cuti dan otomatis **menolak pendaftaran pasien di SIMRS** (BPJS maupun umum) pada seluruh tanggal cuti, selama tidak ada dokter pengganti. Template jadwal mingguan BPJS **tidak diubah**, sehingga hari praktek minggu lain tidak ikut hilang. Untuk menghentikan pendaftaran **Mobile JKN** pada tanggal cuti, atur **Libur Dokter** di portal HFIS.
   - Pasien **umum/non-BPJS** mengikuti jadwal dokter (hari buka/tutup), tetapi **tidak dibatasi kuota** BPJS. Pasien BPJS tetap dibatasi kuota dan kapasitas BPJS.
   - Konfirmasi keberhasilan ditunjukkan dengan pesan *"Berhasil Simpan"*.

2. **Bridging Lihat HFIS**
   - Buka **Bridging HFIS → Manage → Bridging Lihat HFIS**.
   - Pilih **Poliklinik (kode BPJS)** dan **Tanggal** yang ingin dilihat.
   - Klik **Tampilkan** untuk mengambil data jadwal dokter langsung dari server BPJS HFIS.
   - Data jadwal yang ditampilkan merupakan data aktual di sisi BPJS, bukan data lokal SIMRS.

3. **Jadwal Dokter**
   - Buka **Bridging HFIS → Manage → Jadwal Dokter**.
   - Pilih **Poliklinik** dan **Dokter**, lalu pilih **Bulan/Tahun**.
   - Klik **Tampilkan** untuk melihat jadwal dokter lokal SIMRS per bulan.
   - Data ini dapat dijadikan referensi sebelum melakukan update ke HFIS.

## Panduan Admin

1. **Konfigurasi Koneksi BPJS Antrian**
   - Plugin ini menggunakan kredensial dari modul **JKN Mobile** (pengaturan `jkn_mobile`).
   - Pastikan **BpjsConsID**, **BpjsSecretKey**, **BpjsUserKey**, dan **BpjsAntrianUrl** sudah dikonfigurasi di pengaturan modul JKN Mobile.

2. **Pemetaan Dokter dan Poliklinik**
   - Data dokter yang ditampilkan di **Update HFIS** berasal dari tabel `maping_dokter_dpjpvclaim`.
   - Data poliklinik berasal dari tabel `maping_poli_bpjs`.
   - Pastikan pemetaan dokter dan poliklinik RS ke kode BPJS sudah lengkap sebelum menggunakan fitur bridging.

## Catatan

- Perubahan jadwal dokter di mLITE tidak otomatis terkirim ke BPJS HFIS; petugas harus secara manual melakukan **Update HFIS** setiap ada perubahan jadwal.
- Kode poliklinik yang digunakan di HFIS adalah kode BPJS, bukan kode poli internal RS.
- Koneksi ke BPJS HFIS membutuhkan jaringan yang dapat mengakses URL antrian BPJS Kesehatan.
