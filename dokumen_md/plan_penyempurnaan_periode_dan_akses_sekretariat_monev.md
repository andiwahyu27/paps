# Rencana Penyempurnaan Periode dan Akses Sekretariat Monev

Tanggal: 27 November 2026 (WIB).

Status: rencana disusun; implementasi aplikasi belum dimulai.

Dokumen ini melanjutkan [rencana link global monitoring PSTK](plan_link_global_monitoring_pstk.md). Fokus perubahan adalah kejelasan pengeditan periode, penonaktifan tujuan link global, dan akses sekretariat sebagai akun lembaga melalui modal.

## 1. Keputusan perilaku

### Edit periode dan nonaktifkan link global

- Ganti teks **Atur** menjadi **Edit Periode**. Aksi tetap memuat periode yang dipilih ke formulir, dengan penanda **Mengedit periode {tahun}**, fokus atau gulir ke formulir, dan tombol **Batal Edit**.
- Saat membuka edit periode, checkbox **Jadikan tujuan link global** mengikuti status periode tersimpan. Setelah validasi gagal, pilihan terakhir dari pengguna tetap ditampilkan, termasuk pilihan tidak dicentang.
- Pengguna dapat melepas centang pada periode yang menjadi tujuan global, lalu menekan **Simpan Periode**, untuk menonaktifkan tujuan link global.
- Jangan sediakan aksi bernama **Hapus Link Global**: URL permanen tetap ada. Yang dinonaktifkan adalah penunjukan periode tujuannya; jadwal periode, laporan, jawaban, kiriman, dan histori tetap tersimpan.
- Tambahkan penjelasan di formulir: **Lepas centang lalu simpan untuk menonaktifkan link global pada periode ini. Jadwal dan laporan tetap tersimpan.**
- Mengedit periode lain tanpa mencentang checkbox tidak boleh menonaktifkan tujuan global yang sedang aktif.
- Mencentang periode lain memindahkan tujuan global ke periode tersebut secara atomik. Hanya satu periode menjadi tujuan global pada satu waktu.
- Setelah nonaktif, `/monitoring-akreditasi-pstk/lapor` menampilkan **Link pelaporan global sedang tidak aktif. Hubungi sekretariat untuk informasi periode pelaporan.** bagi lembaga. Tampilkan status nonaktif yang jelas juga pada dashboard sekretariat.
- URL tetap dapat disalin dan dibagikan; tampilkan statusnya di dekat URL agar sekretariat memahami keadaan saat ini.
- Penonaktifan ini hanya memengaruhi pintu masuk link global. Akses melalui menu lembaga atau link per lembaga tetap mengikuti aturan periode dan kepemilikan yang sudah ada. Untuk mengakhiri pengisian, sekretariat menggunakan jadwal tutup beserta aturan tenggat yang berlaku.
- Tidak mencakup penghapusan periode atau penghapusan laporan.

### Sekretariat mengakses link global

- Pengunjung belum login tetap diarahkan ke login, kemudian kembali ke URL global melalui alur intended yang sudah tersedia.
- Akun lembaga tetap menjalani alur pelaporan yang sudah ada.
- Akun sekretariat (role 2) dapat membuka URL global dan langsung mendapat modal **Akses sebagai Lembaga**, tanpa halaman 403.
- Modal memakai pola Bootstrap pada `resources/views/components`, khususnya `modal-lihatPelatihan.blade.php`: dialog di tengah, header, tombol tutup, body, dan footer aksi.
- Modal menyediakan pilihan lembaga serta akun PIC dengan nama dan email. Daftar akun hanya berisi role lembaga (role 4) yang terhubung ke profil lembaga yang dipilih. Pilihan lembaga dapat dicari agar mudah digunakan ketika daftar bertambah.
- Lembaga tanpa PIC ditampilkan dengan keterangan **Belum ada akun PIC lembaga** dan tidak dapat dipakai untuk masuk. Lembaga tanpa program terakreditasi tidak perlu disembunyikan; setelah masuk, tampilkan pemberitahuan yang sama seperti akses lembaga biasa.
- Tombol **Masuk sebagai Lembaga** mengalihkan sesi ke akun pilihan, kemudian langsung menuju URL global. Proses login sebagai akun hanya dilakukan setelah tombol ditekan.
- Modal tetap tersedia ketika tujuan global belum ditetapkan atau sedang nonaktif, agar sekretariat dapat memeriksa tampilan tersebut sebagai lembaga.
- Membatalkan atau menutup modal tidak mengubah sesi. Halaman dasar menyediakan tombol **Pilih Akun Lembaga** untuk membuka ulang modal dan **Kembali ke Monitoring & Evaluasi**.
- Ini merupakan akses nyata sebagai lembaga: simpan draf dan kirim laporan mengikuti hak akun tersebut. Cantumkan penjelasan singkat ini di modal.
- Gunakan mekanisme sesi `original_user_id` dan menu kembali ke akun asli yang sudah ada. Pada alur baru ini, kembali ke akun asli diarahkan ke dashboard Monitoring & Evaluasi; alur login sebagai pengguna dari menu lain tetap berjalan seperti sebelumnya.
- Role lain tetap ditolak. Semua pemeriksaan profil, program, kepemilikan laporan, dan tenggat tetap berlaku setelah perpindahan akun.

## 2. Temuan dari kode saat ini

| Area | Kondisi saat ini | Perubahan yang direncanakan |
| --- | --- | --- |
| Tombol Atur | Tautan `?periode={tahun}` mengisi formulir di halaman yang sama | Perjelas label, mode edit, dan posisi formulir |
| Checkbox tujuan | Nilai awal hanya menggunakan `old('activate')` | Ikuti status periode dan pertahankan input setelah validasi gagal |
| Simpan periode | `savePeriod()` hanya mengganti tujuan jika `activate` bernilai benar | Tambahkan pelepasan tujuan secara bersyarat untuk periode yang sedang aktif |
| Tujuan global | `monitoring_reporting_settings.period_id` menunjuk satu periode | Gunakan nilai `null` untuk keadaan nonaktif; periksa dukungan skema sebelum implementasi |
| Akses global | Seluruh `MonitoringAkreditasiController` memakai `auth` dan `is.lembaga` | Beri penanganan khusus untuk aksi global; lindungi aksi laporan lain seperti sebelumnya |
| Login sebagai | `SekretariatController::loginPengguna()` menyimpan akun asal dan menuju beranda | Tambahkan endpoint POST khusus alur monev dengan tujuan internal tetap |
| Kembali ke akun asli | `backToReality()` mengarah ke beranda | Simpan konteks kembali untuk alur monev tanpa mengubah perilaku alur lain |

## 3. Urutan implementasi

### Task 1 — Perjelas formulir edit periode

- [ ] Ubah label tombol dan tambahkan penanda mode edit serta Batal Edit.
- [ ] Saat masuk mode edit, tampilkan status checkbox dari periode yang dipilih.
- [ ] Pastikan hasil validasi gagal mempertahankan tahun, jadwal, checkbox, dan konteks periode yang sedang diedit.
- [ ] Tambahkan input eksplisit untuk nilai checkbox tidak dicentang agar nilai `false` tidak tertukar dengan input yang belum pernah diisi.
- [ ] Simpan identitas periode asli secara tervalidasi. Dalam mode edit, tahun tidak boleh berubah diam-diam menjadi pembuatan periode lain; jadikan tahun hanya-baca dan tetap periksa konsistensinya di server. Pembuatan tahun lain dilakukan setelah keluar dari mode edit.
- [ ] Tambahkan keterangan nonaktif dan status tujuan di dekat URL.

File utama: `resources/views/sekretariat/monitoring-reporting-periods.blade.php`, `app/Http/Controllers/MonitoringSekretariatController.php`.

### Task 2 — Tambahkan penonaktifan tujuan global

- [ ] Periksa migration dan skema dev untuk memastikan `period_id` boleh `null`. Jika perlu penyesuaian skema, gunakan migration baru, bukan mengubah migration yang sudah dijalankan.
- [ ] Validasi checkbox secara eksplisit bersama identitas periode edit.
- [ ] Pada transaksi penyimpanan, kunci baris pengaturan yang sama dengan mekanisme pengaktifan saat ini.
- [ ] Jika dicentang, tetapkan periode tersimpan sebagai tujuan global.
- [ ] Jika tidak dicentang, kosongkan tujuan hanya jika tujuan saat transaksi masih merupakan periode yang diedit. Jangan kosongkan tujuan periode lain.
- [ ] Berikan pesan sukses yang membedakan simpan jadwal, pengaktifan, dan penonaktifan.
- [ ] Perbarui pemberitahuan halaman global untuk keadaan tanpa tujuan dan pertahankan perilaku belum buka, terbuka, serta ditutup.

File utama: `app/Http/Controllers/MonitoringSekretariatController.php`, `app/Models/MonitoringReportingPeriod.php`, `resources/views/lembaga/monitoring-akreditasi/period.blade.php`, dan migration baru hanya jika diperlukan.

### Task 3 — Tampilkan modal pemilihan lembaga bagi sekretariat

- [ ] Pertahankan `auth` pada seluruh controller. Kecualikan hanya aksi `global` dari `is.lembaga`, kemudian batasi aksi tersebut secara eksplisit ke role 2 dan 4.
- [ ] Cabangkan aksi global: sekretariat mendapat halaman pemilih; lembaga menjalani alur pelaporan lama.
- [ ] Buat komponen `resources/views/components/modal-akses-lembaga.blade.php` dengan pola desain komponen yang sudah ada.
- [ ] Buat halaman pembungkus sekretariat, misalnya `resources/views/sekretariat/monitoring-akses-lembaga.blade.php`, menggunakan layout sekretariat yang tersedia.
- [ ] Ambil relasi `Profile::pic()` dengan filter role 4; hanya kirim data nama lembaga, ID, nama akun, dan email yang dibutuhkan modal.
- [ ] Terapkan pilihan akun mengikuti lembaga, keadaan kosong, pencarian lembaga, tombol masuk nonaktif sebelum pilihan valid, dan buka ulang modal setelah validasi gagal.
- [ ] Pastikan GET URL global hanya membaca data dan menampilkan modal; tidak berpindah akun atau membuat laporan.

### Task 4 — Hubungkan login sebagai dan kembali ke sekretariat

- [ ] Tambahkan route POST khusus monev, misalnya `/monitoring-evaluasi/akses-lembaga`, dengan middleware `auth`, `is.sekretariat`, dan CSRF.
- [ ] Validasi ulang akun target di server: akun ada, role 4, profil ada, dan `id_profile` sesuai lembaga yang dipilih. Jangan hanya mengandalkan daftar pada modal.
- [ ] Simpan identitas sekretariat asal serta konteks kembali khusus monev; jangan menimpa akun asal pada sesi penyamaran yang sudah berjalan.
- [ ] Gunakan mekanisme autentikasi yang tersedia dan regenerasi sesi saat pergantian identitas. Redirect tujuan dipatok ke route global, bukan URL bebas dari input.
- [ ] Saat kembali, pastikan akun asal masih ada dan berhak sebagai sekretariat, pulihkan sesi, bersihkan konteks penyamaran, dan arahkan ke Monitoring & Evaluasi.
- [ ] Pastikan tombol kembali dapat dijangkau juga pada halaman global tanpa periode, halaman informasi periode, formulir, dan halaman lihat laporan; periksa layout publik karena belum tentu memakai menu akun layout lembaga.
- [ ] Pertahankan login sebagai dari halaman Pengguna beserta tujuan kembalinya untuk alur lama.

File utama: `routes/web.php`, controller khusus akses monev atau metode terpisah yang sesuai struktur proyek, `app/Http/Controllers/SekretariatController.php`, serta layout pelaporan terkait.

### Task 5 — Verifikasi dan commit

- [ ] Tambahkan pengujian fitur untuk perubahan perilaku di `tests/Feature/MonevAccessTest.php` atau file terpisah jika lebih jelas.
- [ ] Jalankan pengujian akses monev, ekspor, serta pengujian unit monev yang relevan; catat hasil sebenarnya.
- [ ] Lakukan pemeriksaan browser untuk perilaku modal, fokus formulir, tampilan seluler, dan alur kembali ke akun sekretariat.
- [ ] Periksa diff agar hanya perubahan task yang masuk commit. Buat commit berbahasa Indonesia pada setiap checkpoint signifikan yang sudah diverifikasi; push mengikuti instruksi pengguna.

## 4. Kriteria penerimaan

| Skenario | Hasil yang wajib terjadi |
| --- | --- |
| Klik Edit Periode 2026 | Form menampilkan jadwal 2026, penanda edit, dan checkbox sesuai status tujuan |
| Lepas centang periode aktif lalu simpan | Tujuan menjadi kosong; jadwal dan data laporan tetap ada |
| Simpan periode lain tanpa centang | Tujuan global yang sedang aktif tidak berubah |
| Aktifkan tahun lain | URL tetap sama; tujuan berpindah ke satu periode tersebut |
| Validasi tanggal gagal setelah melepas centang | Checkbox tetap kosong dan input jadwal tidak hilang |
| Dua sekretariat mengganti tujuan bersamaan | Tidak ada lebih dari satu tujuan; penonaktifan periode lama tidak menghapus tujuan lain |
| Lembaga membuka global nonaktif | Halaman pemberitahuan tampil; tidak otomatis membuat laporan |
| Sekretariat membuka global | Modal tampil otomatis; sesi masih sekretariat sebelum klik masuk |
| Tutup atau batalkan modal | Sesi tetap sekretariat; modal bisa dibuka ulang |
| Pilih PIC yang valid | Sesi berganti ke PIC; langsung membuka alur global sesuai kondisi saat itu |
| Kirim akun nonlembaga atau PIC dari profil lain | Request ditolak; sesi sekretariat tidak berubah |
| Lembaga mengirim request login sebagai | Ditolak oleh otorisasi |
| Login dari global sebagai tamu | Setelah login kembali ke global; sekretariat mendapat modal, lembaga mendapat alur biasa |
| Periode berubah saat modal terbuka | Setelah masuk, sistem membaca periode terbaru melalui URL global |
| Kembali ke akun asli dari pelaporan | Sekretariat dipulihkan dan kembali ke Monitoring & Evaluasi |
| Pengisian melalui akun PIC | Aturan kepemilikan, jadwal, draf terlambat, dan kiriman terakhir tetap berlaku |
| Login sebagai dari menu Pengguna | Perilaku yang sudah ada tetap berfungsi |

## 5. Batas pekerjaan saat penyusunan rencana

Dokumen ini tidak menerapkan perubahan aplikasi, menjalankan migrasi, mengubah akun, atau mengubah data pelaporan. Perubahan lokal yang sudah ada pada migration monitoring, ringkasan laporan, panduan deploy, serta folder import berada di luar commit rencana ini.
