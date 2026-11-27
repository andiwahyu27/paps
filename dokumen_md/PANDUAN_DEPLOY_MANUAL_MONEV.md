# Panduan Deploy Manual Fitur Monev ke Production

Panduan ini digunakan untuk menerapkan commit `e1b8f828ad07095ef1712cb423b8c627ce3e3399` pada PAPS secara manual melalui SSH dan CloudPanel. Perubahan mencakup kode Laravel, konfigurasi, tampilan, dan empat migration yang mengalihkan alur laporan monitoring ke tabel Monev. Backup database sudah dibuat sebelum langkah ini.

> Jalankan pada maintenance window. Migration mengubah relasi dan mengisi histori. Jangan aktifkan fitur sampai semua migration berhasil dan pemeriksaan data lolos. Jangan menghapus tabel lama `monitoring_reports` atau `monitoring_report_versions`.

## 1. Isi nilai sesuai server

Setelah masuk SSH, tentukan path aplikasi dan nama ZIP. Contoh path di bawah hanya contoh; ganti dengan path aktual dari CloudPanel.

```bash
export APP_DIR="/path/aktual/aplikasi-paps"
export ZIP_NAME="paps-monev-e1b8f82.zip"
export STAGE_DIR="$HOME/deploy-monev-e1b8f82"
```

Jangan menebak `APP_DIR`. Direktori Laravel berisi `artisan`, `.env`, `app/`, `bootstrap/`, dan `public/`.

## 2. Akses SSH ke server production

Dari Terminal Mac:

```bash
ssh USER_SSH@HOST_SERVER
```

Jika provider memberi port SSH khusus:

```bash
ssh -p PORT USER_SSH@HOST_SERVER
```

Gunakan key SSH jika memang sudah disiapkan:

```bash
ssh -i ~/.ssh/NAMA_PRIVATE_KEY -p PORT USER_SSH@HOST_SERVER
```

Setelah tersambung, pastikan akun dan host:

```bash
whoami
hostname
pwd
```

Jangan masukkan password atau private key ke dokumen ini.

## 3. Temukan folder aplikasi dan cek kondisi awal

Lihat direktori web yang umum dipakai CloudPanel:

```bash
ls -la "$HOME/htdocs"
find "$HOME/htdocs" -maxdepth 4 -type f -name artisan -print 2>/dev/null
```

Atur `APP_DIR` memakai hasil pemeriksaan, lalu validasi:

```bash
export APP_DIR="/path/aktual/aplikasi-paps"
test -f "$APP_DIR/artisan" && echo "artisan ditemukan" || echo "STOP: APP_DIR salah"
cd "$APP_DIR"
pwd
test -f .env && echo ".env tersedia" || echo "STOP: .env tidak ditemukan"
php -v
php artisan --version
```

Simpan kondisi awal jika aplikasi merupakan repository Git:

```bash
git rev-parse --short HEAD 2>/dev/null || true
git status --short 2>/dev/null || true
```

## 4. Cara melihat waktu perubahan file/folder

Linux `stat` menampilkan waktu modifikasi isi (`Modify`) dan perubahan metadata (`Change`). Untuk satu file:

```bash
stat -c 'Modify: %y | Change: %z | File: %n' "$APP_DIR/app/Services/MonitoringReportService.php"
```

Untuk folder, `Modify` menunjukkan perubahan daftar isi folder (file ditambah/dihapus/rename), bukan waktu isi semua file di dalamnya diubah:

```bash
stat -c 'Modify folder: %y | Change: %z | Folder: %n' "$APP_DIR/app/Services"
```

Lihat waktu perubahan terbaru untuk file di dalam folder:

```bash
find "$APP_DIR/app/Services" -type f -printf '%TY-%Tm-%Td %TH:%TM:%TS %p\n' | sort -r | head -20
```

Lihat waktu file runtime yang berubah pada commit:

```bash
cd "$APP_DIR"
for f in \
  app/Console/Commands/ImportMonitoringReportHistory.php \
  app/Http/Controllers/MonitoringAkreditasiController.php \
  app/Http/Controllers/MonitoringSekretariatController.php \
  app/Models/Monev.php app/Models/MonevSubmission.php \
  app/Models/MonitoringReportImportSource.php app/Models/MonitoringReportLink.php \
  app/Services/MonitoringReportLinkService.php app/Services/MonitoringReportService.php \
  config/monev.php \
  database/migrations/2026_11_11_000001_prepare_monev_report_relations.php \
  database/migrations/2026_11_11_000002_create_monev_submissions.php \
  database/migrations/2026_11_11_000003_backfill_monev_submissions.php \
  database/migrations/2026_11_11_000004_allow_monev_only_report_relations.php \
  resources/views/lembaga/monitoring-akreditasi/form-content.blade.php \
  resources/views/lembaga/monitoring-akreditasi/index.blade.php \
  resources/views/sekretariat/monitoring-akreditasi-detail.blade.php \
  resources/views/sekretariat/monitoring-evaluasi.blade.php
do
  [ -f "$f" ] && stat -c '%y %n' "$f" || echo "BELUM ADA: $f"
done
```

Jika `stat -c` atau `find -printf` tidak didukung, gunakan:

```bash
ls -lT "$APP_DIR/app/Services/MonitoringReportService.php"
```

Waktu file dari ZIP dapat berubah ketika diekstrak. Gunakan waktu sebagai petunjuk; isi dan daftar file tetap harus diperiksa.

## 5. Siapkan ZIP di komputer lokal

Buat ZIP dari root repository pada commit target. ZIP hanya memuat file runtime yang berubah, tanpa `.env`, `vendor/`, `storage/`, `public/`, file test, dan dokumen rencana.

File runtime yang harus ada:

```text
app/Console/Commands/ImportMonitoringReportHistory.php
app/Http/Controllers/MonitoringAkreditasiController.php
app/Http/Controllers/MonitoringSekretariatController.php
app/Models/Monev.php
app/Models/MonevSubmission.php
app/Models/MonitoringReportImportSource.php
app/Models/MonitoringReportLink.php
app/Services/MonitoringReportLinkService.php
app/Services/MonitoringReportService.php
config/monev.php
database/migrations/2026_11_11_000001_prepare_monev_report_relations.php
database/migrations/2026_11_11_000002_create_monev_submissions.php
database/migrations/2026_11_11_000003_backfill_monev_submissions.php
database/migrations/2026_11_11_000004_allow_monev_only_report_relations.php
resources/views/lembaga/monitoring-akreditasi/form-content.blade.php
resources/views/lembaga/monitoring-akreditasi/index.blade.php
resources/views/sekretariat/monitoring-akreditasi-detail.blade.php
resources/views/sekretariat/monitoring-evaluasi.blade.php
```

Buat ZIP dari Mac di root repository agar nama folder di dalam ZIP tetap relatif terhadap root aplikasi:

```bash
zip -r paps-monev-e1b8f82.zip \
  app/Console/Commands/ImportMonitoringReportHistory.php \
  app/Http/Controllers/MonitoringAkreditasiController.php \
  app/Http/Controllers/MonitoringSekretariatController.php \
  app/Models/Monev.php app/Models/MonevSubmission.php \
  app/Models/MonitoringReportImportSource.php app/Models/MonitoringReportLink.php \
  app/Services/MonitoringReportLinkService.php app/Services/MonitoringReportService.php \
  config/monev.php \
  database/migrations/2026_11_11_000001_prepare_monev_report_relations.php \
  database/migrations/2026_11_11_000002_create_monev_submissions.php \
  database/migrations/2026_11_11_000003_backfill_monev_submissions.php \
  database/migrations/2026_11_11_000004_allow_monev_only_report_relations.php \
  resources/views/lembaga/monitoring-akreditasi/form-content.blade.php \
  resources/views/lembaga/monitoring-akreditasi/index.blade.php \
  resources/views/sekretariat/monitoring-akreditasi-detail.blade.php \
  resources/views/sekretariat/monitoring-evaluasi.blade.php
```

Periksa isi ZIP sebelum mengunggah:

```bash
unzip -l paps-monev-e1b8f82.zip
```

## 6. Upload ZIP menggunakan CloudPanel

Di CloudPanel, buka File Manager website PAPS dan unggah ZIP ke home akun atau direktori staging di luar `public/`, misalnya `/home/USER_SSH/`. Jangan taruh ZIP pada direktori yang dapat diakses dari web.

Setelah upload, dari SSH:

```bash
ls -lh "$HOME/$ZIP_NAME"
```

Jika CloudPanel menyimpan file di lokasi lain, cari dan sesuaikan path:

```bash
find "$HOME" -maxdepth 4 -type f -name "$ZIP_NAME" -print 2>/dev/null
```

Validasi ZIP:

```bash
unzip -t "$HOME/$ZIP_NAME"
unzip -l "$HOME/$ZIP_NAME"
```

Jika tes arsip gagal atau `unzip` belum tersedia, berhenti sebelum menyalin.

## 7. Buat staging dan tinjau file sebelum menimpa

```bash
export STAGE_DIR="$HOME/deploy-monev-e1b8f82"
mkdir -p "$STAGE_DIR"
chmod 700 "$STAGE_DIR"
unzip -q "$HOME/$ZIP_NAME" -d "$STAGE_DIR"
find "$STAGE_DIR" -type f -print | sort
find "$STAGE_DIR" \( -name .env -o -path '*/vendor/*' -o -path '*/storage/*' \) -print
```

Periksa waktu file server dibanding hasil ekstraksi:

```bash
cd "$STAGE_DIR"
find . -type f -print | while read -r rel; do
  target="$APP_DIR/${rel#./}"
  if [ -f "$target" ]; then
    stat -c 'SERVER  %y %n' "$target"
    stat -c 'STAGING %y %n' "$rel"
  else
    echo "FILE BARU: $target"
  fi
done
```

Jika ditemukan file lokal server yang perlu dipertahankan, tinjau dan simpan dahulu. Buat salinan file tujuan yang akan ditimpa:

```bash
export CODE_BACKUP="$HOME/paps-code-before-monev-$(date +%Y%m%d-%H%M%S)"
mkdir -p "$CODE_BACKUP"
cd "$STAGE_DIR"
find . -type f -print | while read -r rel; do
  target="$APP_DIR/${rel#./}"
  if [ -f "$target" ]; then
    mkdir -p "$CODE_BACKUP/$(dirname "${rel#./}")"
    cp -p "$target" "$CODE_BACKUP/${rel#./}"
  fi
done
```

## 8. Salin file runtime

Lakukan saat masa pemeliharaan dan setelah memastikan isi ZIP tepat:

```bash
rsync -av "$STAGE_DIR/" "$APP_DIR/"
```

Jika `rsync` tidak tersedia, salin file satu per satu dengan `cp -p`, pertahankan path relatifnya. Jangan salin seluruh staging ke `public/`.

Pastikan semua file dari staging sudah ada di aplikasi:

```bash
cd "$STAGE_DIR"
find . -type f -print | while read -r rel; do
  target="$APP_DIR/${rel#./}"
  test -f "$target" && echo "OK $target" || echo "GAGAL $target"
done
```

Jangan mengganti `.env`, `APP_KEY`, `vendor/`, `storage/`, atau permission seluruh project.

## 9. Preflight migration

### 9.1 Pastikan koneksi mengarah ke database yang benar

```bash
cd "$APP_DIR"
php artisan config:clear
php artisan migrate:status
grep -E '^(APP_ENV|APP_DEBUG|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|MONEV_USE_NORMALIZED_REPORTS)=' .env
```

Jangan tampilkan `DB_PASSWORD`. Jika `migrate:status` gagal koneksi, target tidak jelas, atau tabel dasar hilang, berhenti.

### 9.2 Pastikan migration prasyarat telah dijalankan

Commit ini bergantung pada skema Monev yang dibuat migration sebelumnya. Periksa status:

```bash
php artisan migrate:status | grep -E '2026_11_06_000001|2026_11_06_000002|2026_11_09_000001|2026_11_10_000001|2026_11_11_00000[1-4]'
```

Prasyarat harus berstatus `Ran`:

```text
2026_11_06_000001_create_monitoring_tables
2026_11_06_000002_create_monitoring_report_links
2026_11_09_000001_create_monitoring_report_import_sources
2026_11_10_000001_create_monev_questionnaire_tables
```

Pastikan tabel lama, relasi, dan tabel Monev tersedia:

```bash
php artisan tinker --execute="dump(collect(['monitoring_reports','monitoring_report_versions','monitoring_report_links','monitoring_report_link_audits','monitoring_report_import_sources','tr_monev','tr_monev_jawaban'])->mapWithKeys(fn(\$t) => [\$t => Illuminate\\Support\\Facades\\Schema::hasTable(\$t)]));"
```

Jika prasyarat belum `Ran` atau tabel yang diperlukan tidak ada, **STOP**. Jangan mencoba menjalankan empat migration baru secara terpisah pada skema yang belum lengkap. Periksa juga bahwa empat migration `2026_11_11_000001` sampai `000004` belum tercatat `Ran` sebelum deployment ini.

### 9.3 Pastikan fitur masih nonaktif

Sebelum migration dan pemeriksaan selesai, pertahankan:

```dotenv
MONEV_USE_NORMALIZED_REPORTS=false
```

Kode memakai nilai default `false`, baris baris ini tidak perlu ditambahkan jika belum ada. Jika flag di production sudah `true`, nonaktifkan secara terencana sebelum deployment, lalu jalankan `php artisan config:clear`. Jangan mengubah nilai `.env` lainnya.

## 10. Jalankan migration

Lakukan pada maintenance window agar tidak ada pengguna menyimpan laporan saat perubahan skema dan backfill berlangsung.

```bash
cd "$APP_DIR"
php artisan migrate --force
```

Laravel akan menjalankan migration yang belum dilakukan, sesuai urutan nama berkas:

1. `2026_11_11_000001_prepare_monev_report_relations` menambahkan `monev_id`, memeriksa pemetaan laporan lama, lalu mengisi relasi.
2. `2026_11_11_000002_create_monev_submissions` membuat tabel arsip kiriman.
3. `2026_11_11_000003_backfill_monev_submissions` menyalin kiriman yang sudah submit dari tabel versi lama tanpa menduplikasi versi.
4. `2026_11_11_000004_allow_monev_only_report_relations` mengizinkan relasi baru hanya memakai `monev_id`.

Output harus menunjukkan semua migration sukses. Jika satu migration gagal, catat error dan jangan langsung menjalankan `migrate:rollback`. Migration pertama dapat menambah kolom/kendala sebelum pengisian; migration terakhir mengubah nullability. Periksa status, skema, dan data aktual sebelum menentukan pemulihan.

## 11. Verifikasi skema dan data

Pastikan empat migration tercatat selesai:

```bash
php artisan migrate:status | grep '2026_11_11_00000[1-4]'
```

Periksa jumlah tabel dan relasi di MySQL/phpMyAdmin. Masuk ke MySQL dengan password prompt:

```bash
mysql -u DB_USERNAME -p DB_DATABASE
```

Jalankan query baca-saja:

```sql
SELECT 'monitoring_reports' AS tabel, COUNT(*) AS jumlah FROM monitoring_reports
UNION ALL SELECT 'monitoring_report_versions', COUNT(*) FROM monitoring_report_versions
UNION ALL SELECT 'tr_monev', COUNT(*) FROM tr_monev
UNION ALL SELECT 'tr_monev_jawaban', COUNT(*) FROM tr_monev_jawaban
UNION ALL SELECT 'monev_submissions', COUNT(*) FROM monev_submissions;

SELECT 'links' AS tabel, COUNT(*) AS total, SUM(monev_id IS NULL) AS monev_kosong
FROM monitoring_report_links
UNION ALL
SELECT 'link_audits', COUNT(*), SUM(monev_id IS NULL)
FROM monitoring_report_link_audits
UNION ALL
SELECT 'import_sources', COUNT(*), SUM(monev_id IS NULL)
FROM monitoring_report_import_sources;

SELECT COUNT(*) AS kiriman_submit_legacy
FROM monitoring_report_versions WHERE submitted_at IS NOT NULL;

SELECT COUNT(*) AS kiriman_arsip_monev FROM monev_submissions;

SELECT COUNT(*) AS relasi_tidak_terpetakan
FROM monitoring_report_links r
LEFT JOIN tr_monev m ON m.id = r.monev_id
WHERE m.id IS NULL;
```

Ulangi query `relasi_tidak_terpetakan` untuk `monitoring_report_link_audits` dan `monitoring_report_import_sources` dengan mengganti tabel `r`. Jumlah `monev_kosong` pada relasi lama semestinya nol. Jumlah kiriman arsip dapat lebih kecil daripada semua versi lama karena hanya versi yang punya `submitted_at` diarsipkan dan versi duplikat dilewati. Bandingkan hasil dengan data production sebelum deployment; jangan mengasumsikan angkanya sama dengan development.

```sql
exit
```

Jika relasi tidak terpetakan, `monev_id` kosong pada baris lama, atau jumlah arsip tidak masuk akal, jangan aktifkan fitur. Simpan hasil query untuk ditinjau.

## 12. Aktifkan mode Monev

Hanya setelah migration sukses dan pemeriksaan data lolos, ubah `.env` melalui CloudPanel File Manager atau editor terminal:

```dotenv
MONEV_USE_NORMALIZED_REPORTS=true
```

Jangan mengganti nilai lain dan jangan menghapus tabel lama. Bersihkan cache konfigurasi dan tampilan:

```bash
cd "$APP_DIR"
php artisan config:clear
php artisan config:cache
php artisan view:clear
php artisan view:cache
```

Periksa log:

```bash
tail -n 100 "$APP_DIR/storage/logs/laravel.log"
```

## 13. Smoke test aplikasi

Uji lewat browser menggunakan akun yang berwenang:

- lembaga membuka daftar monitoring dan URL laporan lama;
- lembaga membuka atau menyimpan draf;
- sekretariat membuka dashboard, detail, dan ekspor laporan;
- link lama menunjuk ke laporan yang tepat;
- alur link serta impor histori yang digunakan berjalan;
- tidak ada HTTP 500 atau error baru di log.

Jangan memasukkan data sintetis ke production. Untuk uji simpan, gunakan laporan uji yang disepakati atau tindakan bisnis yang memang berwenang dilakukan.

## 14. Pemulihan jika ada masalah

Jika masalah terjadi sebelum flag aktif, biarkan fitur nonaktif. Migration yang sudah selesai mungkin tetap mengubah skema; jangan menjalankan rollback tanpa pemeriksaan. File kode dapat dipulihkan dari `$CODE_BACKUP` setelah penyebab masalah diketahui.

Jika masalah terjadi setelah flag aktif:

1. Aktifkan maintenance mode atau jeda akses tulis melalui prosedur CloudPanel.
2. Atur `MONEV_USE_NORMALIZED_REPORTS=false`, lalu jalankan `php artisan config:clear`.
3. Periksa kiriman baru setelah cutover dan rekonsiliasi dahulu.
4. Pulihkan file dari `$CODE_BACKUP` bila memang diperlukan.
5. Pemulihan database dari backup adalah pilihan terakhir karena perubahan setelah waktu backup akan hilang.

Migration backfill sengaja mempertahankan arsip saat kode di-rollback. Jangan menghapus `monev_submissions`, `tr_monev`, `monitoring_reports`, atau `monitoring_report_versions` saat pemulihan.

## 15. File commit yang tidak perlu diunggah

File berikut adalah dokumentasi/pengujian dan tidak diperlukan di runtime production:

```text
dokumen_md/plan_cutover_monev.md
phpunit.xml
tests/Feature/MonevAccessTest.php
tests/Feature/MonevExportTest.php
tests/Support/check-monev-cutover.php
```

`composer.json`, `composer.lock`, dan asset frontend tidak berubah pada commit ini. Karena itu Composer dan frontend build tidak termasuk langkah utama. Jangan menjalankan `composer update` atau `npm install` untuk deployment ini.
