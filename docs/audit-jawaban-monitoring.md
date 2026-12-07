# Audit pembacaan jawaban monitoring

## Jalur data

| Jalur | Sumber jawaban aktif | Riwayat kiriman |
| --- | --- | --- |
| Laporan lama (`monitoring_reports`) | `monitoring_report_versions.answers` pada versi terbaru | Versi dengan `submitted_at` dan `submitted_version` |
| Monev (`tr_monev`) | `tr_monev_jawaban` per pertanyaan | `monev_submissions.answers` |
| Laporan lama yang sudah disinkronkan | Kedua sumber ada selama peralihan | Kiriman lama disalin ke `monev_submissions` |

Form akun dan link sekretariat memakai pembaca jawaban yang sama di `MonitoringAkreditasiController`. Detail dan ekspor sekretariat memakai `MonitoringSekretariatController`. Tampilan kiriman resmi setelah tenggat membaca `latestSubmission`, sehingga draf revisi tidak mengganti arsip kiriman.

## Temuan dan perbaikan

Sebelumnya pembaca form mengambil `tr_monev_jawaban` lebih dulu. Bila hanya sebagian pertanyaan tersinkron, hasil parsial dianggap lengkap. Nilai pilihan dalam JSON versi laporan masih ada, tetapi dropdown pada form tampil kosong. Penyimpanan draf berikutnya dapat menulis ulang jawaban parsial itu.

`currentAnswers` kini memakai JSON versi terbaru selama nomor `edit_version` laporan lama dan Monev masih sama. Setelah Monev diedit sendiri, nomor versi berubah dan jawaban aktif Monev kembali menjadi sumber utama. Pembaca detail dan ekspor sekretariat memakai aturan yang sama. Jika tabel lama telah dihapus, pembaca langsung memakai tabel Monev.

## Audit migrasi

- `monev:backfill` mengubah versi lama menjadi baris per pertanyaan dan melewati laporan yang sudah mempunyai pasangan Monev. Opsi `--repair-participants` hanya memulihkan 12a dan 12b; opsi itu tidak memulihkan pilihan dropdown yang hilang.
- Migrasi `backfill_monev_submissions` menyalin versi **terkirim** ke arsip kiriman Monev. Draf terbaru tidak masuk ke arsip kiriman; draf berada di `tr_monev_jawaban`.
- Migrasi penghapusan tabel lama bersifat manual. Pemeriksaannya memastikan arsip tabel lama identik dan relasi ID sudah terpetakan, tetapi belum membandingkan isi `answers` dengan seluruh baris `tr_monev_jawaban`. Karena itu, migrasi tersebut belum aman dijalankan pada data yang jawaban aktifnya belum lengkap. Lakukan rekonsiliasi isi jawaban dan verifikasi hasilnya sebelum menghapus tabel lama.

Audit ini menilai kode dan pengujian lokal; tidak mengubah data laporan pada database operasional.
