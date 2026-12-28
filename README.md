# GovFac-Report

Aplikasi pelaporan kerusakan fasilitas umum. Berjalan di https://govfac-report.vercel.app (server backend tidur saat tidak dipakai, jadi pembukaan pertama bisa menunggu 1–2 menit).

| Folder | Isi | Panduan |
| --- | --- | --- |
| [`backend/`](backend) | API Laravel 13 (modular monolith), PostgreSQL, Redis, Docker | [backend/README.md](backend/README.md) |
| [`frontend/`](frontend) | Aplikasi web React + Vite + Tailwind | [frontend/README.md](frontend/README.md) |

## Tampilan

Data dan foto di gambar ini hanya contoh; fotonya dari [Unsplash](https://unsplash.com/license).

### Web

| | |
| --- | --- |
| ![Halaman depan Benahi dengan ajakan membuat akun dan mengirim laporan](docs/screenshots/web-halaman-depan.webp)<br>**Halaman depan** | ![Halaman Komunitas berisi ringkasan laporan sendiri dan laporan warga lain](docs/screenshots/web-komunitas.webp)<br>**Komunitas (warga)**: pantau laporan sendiri dan dukung laporan warga lain |
| ![Dashboard Admin dengan daftar laporan yang menunggu keputusan](docs/screenshots/web-admin-dashboard.webp)<br>**Dashboard Admin**: laporan yang paling perlu diputuskan tampil di atas | ![Laporan masuk dengan antrean di kiri dan laporan terpilih di kanan](docs/screenshots/web-laporan-masuk.webp)<br>**Laporan masuk (Admin)**: pilih di kiri, putuskan di kanan |
| ![Daftar panggilan hotline yang sudah diringkas](docs/screenshots/web-hotline.webp)<br>**Hotline (Admin)**: telepon warga diringkas dan bisa dijadikan laporan | ![Dashboard Pemerintah dengan laporan yang perlu disahkan](docs/screenshots/web-pemerintah-dashboard.webp)<br>**Dashboard Pemerintah**: laporan yang perlu disahkan dan dijadwalkan |

### HP

| Komunitas | Buat laporan | Laporan saya | Laporan masuk (Admin) |
| --- | --- | --- | --- |
| ![Halaman Komunitas di HP](docs/screenshots/hp-komunitas.webp) | ![Langkah pertama membuat laporan di HP](docs/screenshots/hp-buat-laporan.webp) | ![Daftar laporan saya beserta tahapnya di HP](docs/screenshots/hp-laporan-saya.webp) | ![Antrean laporan Admin di HP](docs/screenshots/hp-laporan-masuk.webp) |

## Menjalankan keduanya

Backend (API di `http://localhost:8000/api/v1`):

```bash
cd backend
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan jwt:secret
docker compose exec app php artisan migrate
```

Frontend (web di `http://localhost:5173`):

```bash
cd frontend
cp .env.example .env
npm install
npm run dev
```

## Dokumen

- [PRD Backend](#prd-backend): [user flow](#user-flow-per-peran), [ERD](#model-data-erd), [API contract](#api-contract), [transisi status](#transisi-status), [validasi AI](#validasi-ai), [hotline pengaduan](#hotline-pengaduan), [pertanyaan terbuka](#pertanyaan-terbuka)
- [Call Transcript](backend/docs/CALL-TRANSCRIPT.md): setup hotline (Google Drive, Gemini, dan ponsel). Bagian API di berkas itu masih menulis path lama; yang berlaku ada di [API Hotline](#hotline)
- [Deploy dan rollback](backend/docs/DEPLOY.md): cara merilis, kembali ke versi lama, dan memulihkan basis data
- [Aturan tim backend](backend/docs/ATURAN-TIM.md): pembagian berkas, arsitektur, dan alur kerja PR
- [Panduan Sprint 1](backend/docs/sprint-1/README.md): pembagian PBI per developer
- [Sambungan frontend ke API](frontend/README.md#sambungan-ke-backend): fitur mana yang sudah memakai API asli

## PRD Backend

Versi 29 November 2026; penomoran disamakan dengan Jira (proyek SCRUM) pada 13 Desember 2026, lalu bagian Admin, hotline, dan validasi AI disamakan dengan kode pada 29 Desember 2026. Nomor PBI hanya dipakai untuk user story; pekerjaan teknis dirujuk dengan kode tiket Jira (`SCRUM-n`). Acuan pengerjaan backend: user flow, ERD, API contract, dan transisi status. Semua path relatif terhadap folder `backend/`.

### Ringkasan

Backend GovFac-Report menyediakan satu API untuk tiga peran (User, Admin, Pemerintah) yang membawa laporan kerusakan fasilitas umum dari warga sampai terjadwal untuk diperbaiki.

**Masalah.** Banyak fasilitas umum di Surabaya rusak dan tidak terurus. Aplikasi pelaporan serupa lambat memvalidasi laporan dan terlalu rumit, sehingga pemerintah enggan memakainya.

**Solusi dari sisi backend.**

- Validasi AI berjalan sesaat setelah laporan dikirim, sehingga admin hanya memeriksa laporan yang sudah tersaring.
- Pemerintah hanya menerima laporan yang sudah disetujui admin, tanpa perlu menyaring sendiri.
- Setiap perubahan status dan jadwal tercatat, dan jadwal tidak bisa dihapus, agar komitmen perbaikan dapat dipertanggungjawabkan ke publik.
- Warga yang tidak memakai aplikasi bisa melapor lewat telepon. Rekaman hotline ditranskrip dan diringkas Gemini secara otomatis, lalu admin menjadikannya laporan yang masuk alur yang sama.

### Tujuan dan lingkup

PRD ini mencakup logika backend untuk PBI-1 sampai PBI-34, sama dengan Jira:

- PBI-1 sampai PBI-22: aplikasi pelaporan, selesai di sprint 1 sampai 5.
- PBI-23 sampai PBI-34: rekaman panggilan (modul `CallTranscript`). Awalnya dashboard pribadi, sekarang menjadi [Hotline Pengaduan](#hotline-pengaduan) untuk semua Admin.

Pekerjaan teknis tidak diberi nomor PBI dan dirujuk dengan kode tiket Jira: integrasi frontend (SCRUM-77 sampai SCRUM-80), validator AI (SCRUM-81), uji end-to-end (SCRUM-93), dan deploy (SCRUM-60 sampai SCRUM-71: CI/CD, Azure, Vercel). Deploy tidak dirinci di dokumen ini, lihat [DEPLOY.md](backend/docs/DEPLOY.md). Butir Hotline Pengaduan diberi kode HP-1 sampai HP-11 agar tidak tertukar dengan nomor PBI.

**Tujuan**

- Satu REST API yang melayani ketiga peran dengan hak akses terpisah.
- Laporan bergerak melalui status yang jelas, dan setiap transisi hanya bisa dipicu oleh peran yang berwenang.
- Hasil validasi AI tersedia sebelum admin membuka laporan.
- Riwayat status dan perubahan jadwal tersimpan permanen dan tidak bisa diubah.

**Termasuk lingkup**

- Autentikasi, otorisasi berbasis peran, dan notifikasi dalam aplikasi.
- Pengelolaan laporan: buat, edit, batal, like, cari, dan filter.
- Validasi AI, verifikasi admin, persetujuan dan tanda tangan pemerintah, penjadwalan.
- Pembuatan PDF laporan dan penyimpanan foto bukti.
- Statistik untuk dashboard User dan Admin.
- Validasi AI atas foto dan teks laporan dengan Claude (Anthropic).
- Hotline Pengaduan untuk Admin: rekaman dari HP ke Google Drive, transkrip, ringkasan, dan tindak lanjut oleh Gemini, konversi menjadi laporan, serta retensi.
- Penyambungan layar frontend yang sudah ada ke API (SCRUM-77 sampai SCRUM-80).

**Di luar lingkup saat ini**

- Rincian deploy dan infrastruktur produksi (SCRUM-60 sampai SCRUM-71).
- Aplikasi perekam panggilan di HP hotline. Memakai aplikasi pihak ketiga (Cube ACR atau ACR Phone) yang menyimpan rekaman ke Google Drive.
- Telepon real-time (IVR, antrean panggilan, transkrip langsung saat panggilan berlangsung).
- Integrasi langsung ke sistem milik pemerintah di luar aplikasi ini; penyaluran dilakukan di dalam aplikasi dan lewat PDF.
- Pelacakan pengerjaan di lapangan setelah jadwal ditetapkan.

### Peran dan hak akses

Setiap akun memiliki tepat satu peran, dan backend menolak permintaan di luar hak peran tersebut dengan `403`.

| Peran | Cara akun dibuat | Boleh | Tidak boleh |
| --- | --- | --- | --- |
| User (warga) | Registrasi mandiri | Membuat, mengedit, dan membatalkan laporan miliknya; melihat dan memberi like laporan orang lain; mengunduh PDF laporannya | Mengubah status laporan; melihat data pribadi pelapor lain |
| Admin | Dibuat lewat seed atau oleh admin lain | Melihat semua laporan; approve atau reject dengan catatan; export PDF; meneruskan ke pemerintah; mengelola panggilan hotline dan menjadikannya laporan | Mengubah isi laporan warga; menandatangani atau menjadwalkan |
| Pemerintah | Dibuat oleh admin | Melihat laporan yang sudah diteruskan admin; menyetujui dan menandatangani; membuat dan mengubah jadwal | Melihat laporan yang belum lolos admin; menghapus jadwal; mengakses rekaman hotline |

Aturan kepemilikan: User hanya bisa mengubah laporan dengan `reporter_id` miliknya sendiri. Laporan orang lain tampil di feed komunitas tanpa email atau data kontak pelapor.

### Arsitektur dan tech stack

Backend dibangun dengan Laravel 13 sebagai modular monolith: satu aplikasi, dipecah menjadi modul per domain, dan setiap modul memakai lapisan yang sama, sehingga tiap anggota tim bisa memegang satu modul.

| Komponen | Pilihan |
| --- | --- |
| Framework | Laravel 13, PHP 8.3 atau lebih baru |
| Autentikasi | JWT yang disimpan di cookie httpOnly (paket php-open-source-saver/jwt-auth, kompatibilitas dengan Laravel 13 perlu dicek saat instalasi) |
| Basis data | PostgreSQL 16 (asumsi, lihat pertanyaan terbuka) |
| Antrean dan cache | Redis dengan Laravel Queue, untuk validasi AI, PDF, dan notifikasi |
| Penyimpanan berkas | Laravel Filesystem: disk lokal saat pengembangan, Azure Blob Storage di produksi |
| PDF | `barryvdh/laravel-dompdf` |
| AI | Claude (Anthropic) untuk validasi laporan dan Google Gemini untuk transkrip hotline. Keduanya dipanggil lewat HTTP client bawaan Laravel dengan keluaran JSON terstruktur |
| Real-time | Laravel Reverb (WebSocket), untuk menampilkan proses validasi AI secara langsung |
| Sinkronisasi rekaman | Scheduler Laravel yang membaca perubahan folder Google Drive tiap menit |
| Kontainer | Docker multi-stage build dan Docker Compose |

#### Modul

| Modul | PBI | Tanggung jawab | Tabel yang dimiliki |
| --- | --- | --- | --- |
| Auth | 1, 2 | Registrasi, login, logout, reset password, pembuatan akun admin dan pemerintah | `users` |
| Notification | 3, 14 | Menyimpan dan menyajikan notifikasi; mendengarkan event dari modul lain | `notifications` |
| Report | 5, 7, 8, 9, 10 | Buat, edit, batal, detail, riwayat status, PDF; satu-satunya pemilik transisi status | `reports`, `report_photos`, `tags`, `report_tag`, `report_status_histories` |
| AiValidation | 6, SCRUM-81 | Job validasi AI dan penyimpanan hasilnya; implementasi Claude, Gemini, dan berbasis aturan dari `AiValidator` | `ai_validations` |
| CallTranscript | 23–34, HP-1–HP-11 | Hotline Pengaduan: deteksi rekaman di Google Drive, transkrip dan ringkasan dengan Gemini, riwayat dan detail panggilan, tindak lanjut, konversi ke laporan, retensi | `calls`, `call_segments`, `call_action_items`, `call_sync_states` |
| Community | 11, 12 | Feed, like, pencarian, dan filter | `report_likes` |
| Verification | 15, 16, 17 | Antrean dan riwayat admin, approve, reject, teruskan ke pemerintah | tidak ada |
| Government | 18, 19, 20, 21, 22 | Daftar laporan pemerintah, persetujuan bertanda tangan, jadwal, audit perubahan jadwal | `gov_approvals`, `schedules`, `schedule_changes` |
| Analytics | 4, 13 | Statistik pribadi dan statistik admin (hanya membaca) | tidak ada |
| Shared | semua | Enum status, format respons, penanganan error, helper berkas | tidak ada |

#### Lapisan di dalam setiap modul

```
app/Modules/Report/
  Http/
    Controllers/     menerima request, memanggil service, mengembalikan Resource
    Requests/        FormRequest: validasi dan otorisasi input
    Resources/       bentuk JSON keluaran
  Services/          aturan bisnis dan transaksi
  Repositories/      seluruh query Eloquent
  Models/            model Eloquent dan relasi
  Policies/          hak akses per objek
  Events/ Listeners/ Jobs/
  Contracts/         interface yang boleh dipakai modul lain
  Database/          Migrations, Factories, Seeders
  Routes/api.php
  Tests/
  Providers/ReportServiceProvider.php
```

Aturan antar lapisan dan antar modul:

- Arah panggilan hanya satu: Controller ke Service ke Repository ke Model. Controller tidak berisi query dan Service tidak menyentuh `Request`.
- Modul lain hanya boleh memakai interface di `Contracts/` atau mendengarkan event; tidak mengimpor Service, Repository, atau Model modul lain secara langsung.
- Status laporan hanya berubah lewat `ReportStatusService` di modul Report, yang memeriksa transisi dan menulis riwayat dalam satu transaksi.
- Setiap modul mendaftarkan route, migration, dan binding miliknya lewat ServiceProvider sendiri, sehingga pekerjaan antar anggota jarang bentrok di berkas yang sama.
- Event utama: `ReportSubmitted`, `ReportValidated`, `ReportDecided`, `ReportForwarded`, `ReportGovApproved`, `ScheduleCreated`, `ScheduleChanged`, `CallProcessed`. Modul Notification dan AiValidation bereaksi terhadap event ini.
- Modul CallTranscript membuat laporan hotline lewat interface `ReportCreator` di `Report/Contracts`, bukan dengan menulis tabel `reports` sendiri.

#### Docker multi-stage build

Satu `Dockerfile` menghasilkan image pengembangan dan image produksi dari dasar yang sama. Cara merilisnya ada di [DEPLOY.md](backend/docs/DEPLOY.md).

| Stage | Dasar | Isi |
| --- | --- | --- |
| `vendor` | `composer:2` | `composer install --no-dev` dengan cache layer dari `composer.json` dan `composer.lock` |
| `base` | `php:8.3-fpm-alpine` | Ekstensi PHP: `pdo_pgsql`, `redis`, `gd`, `zip`, `intl`, `opcache` |
| `dev` | `base` | Composer, dependensi dev, Xdebug; kode di-mount sebagai volume |
| `production` | `base` | Salinan kode dan `vendor` dari stage `vendor`, cache config dan route, user non-root |

Docker Compose untuk pengembangan lokal menjalankan delapan layanan: `app` (PHP-FPM, target `dev`), `nginx`, `postgres`, `redis`, dan empat proses dari image yang sama: `queue` (worker umum), `calls-worker` (transkripsi hotline), `scheduler`, dan `reverb` (WebSocket).

### User flow per peran

Satu laporan berpindah dari User ke AI, ke Admin, lalu ke Pemerintah, dan hanya bisa kembali ke User lewat penolakan.

```mermaid
flowchart LR
    subgraph U[User]
        kirim["Kirim laporan"]
        perbaiki["Perbaiki laporan<br/><small>rejected</small>"]
    end
    subgraph AI[AI]
        validasi["Validasi otomatis<br/><small>ai_validation</small>"]
    end
    subgraph A[Admin]
        tinjau["Tinjau: approve atau reject<br/><small>admin_review</small>"]
        teruskan["Teruskan ke pemerintah<br/><small>approved</small>"]
    end
    subgraph G[Pemerintah]
        setujui["Setujui dan tanda tangani<br/><small>forwarded</small>"]
        jadwalkan["Tetapkan jadwal<br/><small>gov_approved</small>"]
        terjadwal(["Terjadwal<br/><small>scheduled</small>"])
    end

    kirim --> validasi
    validasi -- "pass / flag" --> tinjau
    validasi -. "fail" .-> perbaiki
    tinjau -- "approve" --> teruskan
    tinjau -. "reject + catatan" .-> perbaiki
    perbaiki -- "kirim ulang, revisi +1" --> validasi
    teruskan --> setujui
    setujui --> jadwalkan
    jadwalkan --> terjadwal
```

Teks kecil di tiap kotak adalah status laporan selama menunggu di langkah itu. Penolakan oleh AI maupun admin sama-sama berakhir di "Perbaiki laporan", dan hasil perbaikan divalidasi ulang dari awal.

#### User

1. Registrasi lalu login (`POST /auth/register`, `POST /auth/login`); notifikasi login tercatat.
2. Membuka dashboard: statistik pribadi (`GET /me/report-stats`) dan daftar laporannya (`GET /reports/mine`).
3. Mengisi formulir dan mengirim laporan (`POST /reports`); laporan masuk `ai_validation`.
4. Memantau status dan linimasa (`GET /reports/{id}`, `GET /reports/{id}/history`).
5. Jika ditolak: membaca catatan, memperbaiki, dan mengirim ulang (`PUT /reports/{id}`).
6. Jika masalah sudah selesai sendiri: membatalkan laporan (`POST /reports/{id}/cancel`), selama belum disetujui pemerintah.
7. Kapan saja: menjelajah feed, mencari, memfilter, dan memberi like (`GET /feed`, `PUT /reports/{id}/like`).
8. Mengunduh PDF laporannya (`GET /reports/{id}/pdf`) dan melihat jadwal setelah ditetapkan (`GET /reports/{id}/schedule`).

#### Admin

1. Login; lencana notifikasi menunjukkan laporan baru (`GET /notifications/unread-count`).
2. Membuka **Dashboard**: laporan yang harus diputuskan tampil paling atas (`GET /admin/reports/queue`), di sampingnya hasil peninjauan per 7 hari, 30 hari, semua, atau tanggal pilihan (`GET /admin/stats`), dan tindak lanjut hotline yang belum selesai.
3. Membuka **Laporan masuk**, terurut dari like terbanyak lalu yang paling lama menunggu. Di desktop daftar ada di kiri dan laporan terpilih di kanan; di HP keduanya bergantian.
4. Memeriksa foto, isi, dan hasil AI laporan terpilih (`GET /admin/reports/{id}`), lalu menyetujui (`POST .../approve`) atau menolak dengan kategori alasan dan catatan (`POST .../reject`). Laporan otomatis pindah ke riwayat dan laporan berikutnya terbuka.
5. Setelah menyetujui: meneruskan ke pemerintah (`POST .../forward`) saat itu juga, atau nanti dari Riwayat keputusan.
6. Meninjau **Riwayat keputusan** (`GET /admin/reports/history`): mencari, menyaring, dan meneruskan laporan yang sudah disetujui tetapi belum diteruskan.
7. Bila perlu membuka detail lengkap laporan: peta, linimasa status, catatan saat menyetujui, dan unduh PDF.
8. Membuat akun petugas Admin atau Pemerintah di **Buat akun** (`POST /admin/users`); pemilik akun membuat password sendiri lewat tautan di email.

#### Pemerintah

1. Login dengan akun yang dibuat admin.
2. Membuka dashboard: hanya laporan yang sudah diteruskan admin (`GET /gov/reports`).
3. Membuka antrean laporan yang menunggu persetujuan (`GET /gov/reports/queue`) dan detailnya.
4. Menyetujui dan membubuhkan tanda tangan (`POST /gov/reports/{id}/approve`); PDF resmi dibuat ulang.
5. Menetapkan jadwal pengerjaan (`POST /gov/reports/{id}/schedule`); pelapor menerima notifikasi.
6. Bila perlu, mengubah atau memundurkan tanggal dengan alasan (`PATCH /gov/reports/{id}/schedule`); jadwal tidak bisa dihapus.

#### Admin: Hotline Pengaduan

1. Warga menelepon nomor hotline. Rekaman ditranskrip dan diringkas otomatis (lihat [Hotline Pengaduan](#hotline-pengaduan)); semua Admin menerima notifikasi saat hasilnya siap.
2. Membuka **Hotline**: mencari kata di percakapan, judul, atau ringkasan, dan menyaring per kategori, status, atau tanggal (`GET /admin/calls`).
3. Bila pengaduan menyangkut fasilitas umum: menekan **Jadikan laporan** langsung dari daftar atau dari detail (`POST /admin/calls/{id}/report`) dan mengisi lokasinya. Laporan langsung masuk `admin_review` dan mengikuti alur Admin di atas.
4. Membuka detail bila perlu: ringkasan, tindak lanjut, transkrip berbentuk percakapan, dan pemutar audio (`GET /admin/calls/{id}`, `GET /admin/calls/{id}/audio`).
5. Mencentang janji yang sudah dikerjakan di tab **Tindak lanjut** (`PATCH /admin/calls/action-items/{id}`).
6. Bila pemrosesan gagal: memproses ulang (`POST /admin/calls/{id}/retry`).

#### Transisi status

Transisi di luar tabel ini ditolak dengan `409`.

| Dari | Ke | Pemicu | Syarat |
| --- | --- | --- | --- |
| (baru) | `ai_validation` | User | Formulir lolos validasi input |
| `ai_validation` | `admin_review` | Sistem | Verdict AI `pass` atau `flag` |
| `ai_validation` | `rejected` | Sistem | Verdict AI `fail`, alasan disimpan sebagai catatan |
| `admin_review` | `approved` | Admin |  |
| `admin_review` | `rejected` | Admin | Kategori alasan dan catatan wajib |
| `rejected` | `ai_validation` | User pemilik | Laporan diedit; `revision` bertambah 1 |
| `approved` | `forwarded` | Admin |  |
| `forwarded` | `gov_approved` | Pemerintah | Tanda tangan terlampir |
| `gov_approved` | `scheduled` | Pemerintah | Jadwal valid |
| `ai_validation`, `admin_review`, `approved`, `forwarded` | `cancelled` | User pemilik |  |
| (baru, dari panggilan hotline) | `admin_review` | Admin | Panggilan berstatus `done` dan belum pernah dijadikan laporan. Pelapor tercatat sebagai admin yang membuat; nomor penelepon disimpan di panggilan, bukan di laporan. |

`cancelled` dan `scheduled` adalah status akhir. Mengubah jadwal tidak mengubah status. Laporan dari hotline tidak melewati `ai_validation`, karena isinya sudah diperiksa admin saat mendengarkan panggilan.

### Kebutuhan fungsional

Setiap PBI di bawah diterjemahkan menjadi perilaku backend dan kriteria penerimaan yang bisa diuji lewat API.

#### User (PBI-1 sampai PBI-12)

| PBI | Perilaku backend | Kriteria penerimaan |
| --- | --- | --- |
| PBI-1 Registrasi & Login | Registrasi dengan nama, email, dan password. Login memasang JWT di cookie httpOnly dan mengembalikan data user beserta perannya; token tidak pernah muncul di body respons. | Email ganda ditolak `422`. Password minimal 8 karakter dan disimpan sebagai hash. Kredensial salah dijawab `401` dengan pesan yang sama untuk email maupun password. |
| PBI-2 Lupa Password | Permintaan reset mengirim tautan bertoken ke email. Token dipakai untuk menetapkan password baru. | Jawaban selalu `200`, terdaftar atau tidak. Token berlaku 30 menit dan sekali pakai. Setelah reset, semua token lama dicabut. |
| PBI-3 Notifikasi Login | Setiap login berhasil membuat notifikasi berisi waktu dan perangkat. | Notifikasi muncul di daftar notifikasi user paling lambat 5 detik setelah login. |
| PBI-4 Statistik Laporan Pribadi | Mengembalikan jumlah laporan user: total diajukan, disetujui, ditolak, dan masih diproses. | Angka sama dengan hasil hitung laporan milik user tersebut. Laporan dibatalkan dihitung terpisah. |
| PBI-5 Formulir Laporan | Menerima judul, deskripsi, 1 sampai 5 foto bukti, dan 1 sampai 5 tagar kategori. | Judul maksimal 100 karakter, deskripsi maksimal 2.000. Foto hanya JPEG atau PNG, maksimal 5 MB per berkas. Laporan tersimpan dengan status `ai_validation`. |
| PBI-6 AI Validasi Laporan | Laporan baru atau hasil edit masuk antrean validasi AI secara otomatis. | Hasil tersimpan paling lambat 60 detik. User tidak menunggu: respons pengiriman kembali sebelum validasi selesai. |
| PBI-7 Status Laporan | Mengembalikan status terkini dan linimasa seluruh perubahan status beserta waktu, pelaku, dan catatan. | Setiap transisi menambah tepat satu baris riwayat. Catatan penolakan terlihat oleh pelapor. |
| PBI-8 Edit Laporan | Pelapor mengubah isi laporan yang berstatus `rejected`, lalu laporan kembali ke `ai_validation`. | Edit pada status lain ditolak `409`. Catatan admin sebelumnya tetap ada di riwayat. Nomor revisi bertambah 1. |
| PBI-9 Pembatalan Laporan | Pelapor membatalkan laporannya selama pemerintah belum menyetujui. | Berhasil pada `ai_validation`, `admin_review`, `approved`, `forwarded`. Ditolak `409` mulai `gov_approved`. Status `cancelled` bersifat final. |
| PBI-10 Unduh PDF Laporan | Menghasilkan PDF berisi nomor laporan, isi, foto, status, dan riwayat. | Hanya pelapor, admin, dan pemerintah yang bisa mengunduh. PDF memuat tanggal cetak. |
| PBI-11 Report and Like Activity | Feed komunitas menampilkan laporan yang sudah lolos validasi AI. User memberi atau mencabut like. | Satu user satu like per laporan; permintaan berulang tidak menambah hitungan. Laporan `rejected` dan `cancelled` tidak tampil di feed. |
| PBI-12 Filtering Report Activity | Feed mendukung pencarian teks, filter status, criticality, dan tagar, serta urutan berdasarkan like terbanyak atau terbaru. | Filter bisa digabung. Hasil berhalaman, 20 item per halaman secara bawaan. |

#### Admin (PBI-13 sampai PBI-17)

| PBI | Perilaku backend | Kriteria penerimaan |
| --- | --- | --- |
| PBI-13 Statistik Laporan Pengguna | Mengembalikan jumlah laporan masuk, disetujui, dan ditolak, serta rincian penolakan per kategori alasan. | Bisa dibatasi rentang tanggal. Jumlah per kategori alasan sama dengan total ditolak. |
| PBI-14 Notifikasi Laporan Masuk | Laporan yang masuk `admin_review` membuat notifikasi untuk semua admin. Tersedia endpoint jumlah belum dibaca. | Notifikasi muncul paling lambat 5 detik setelah validasi AI selesai. Menandai dibaca hanya berlaku untuk admin itu sendiri. |
| PBI-15 Detail Report | Admin melihat isi laporan, foto, hasil AI, dan jumlah like, lalu memutuskan approve atau reject. | Reject wajib menyertakan kategori alasan dan catatan minimal 10 karakter. Keputusan hanya bisa diambil pada status `admin_review`. Pelapor menerima notifikasi. |
| PBI-16 Auto Switch Status Report | Antrean aktif adalah laporan berstatus `admin_review`; riwayat adalah laporan yang sudah diputuskan. Tidak ada aksi pindah manual. | Laporan hilang dari antrean dan muncul di riwayat pada permintaan berikutnya setelah keputusan. Antrean diurutkan dari like terbanyak, lalu yang paling lama menunggu. |
| PBI-17 Export PDF & Government Submission | Admin mengunduh PDF laporan `approved` dan meneruskannya ke pemerintah, sehingga status menjadi `forwarded`. | Hanya laporan `approved` yang bisa diteruskan. Akun pemerintah menerima notifikasi. Meneruskan dua kali ditolak `409`. |

#### Pemerintah (PBI-18 sampai PBI-22)

| PBI | Perilaku backend | Kriteria penerimaan |
| --- | --- | --- |
| PBI-18 Simple Dashboard (Report List) | Mengembalikan daftar laporan berstatus `forwarded`, `gov_approved`, dan `scheduled`. | Laporan pada status lain tidak pernah muncul, termasuk lewat akses langsung dengan ID (`404`). |
| PBI-19 Verified Reports Dashboard | Antrean kerja pemerintah: laporan `forwarded` yang menunggu persetujuan, dengan detail lengkap dan PDF. | Diurutkan dari criticality tertinggi, lalu like terbanyak. |
| PBI-20 Digital Signature & Report Approval | Pejabat menyetujui laporan dan membubuhkan tanda tangan. Backend menyimpan gambar tanda tangan, nama, jabatan, waktu, dan hash dokumen, lalu membuat ulang PDF. | Hanya pada status `forwarded`. PDF baru memuat blok pengesahan. Status menjadi `gov_approved` dan persetujuan tidak bisa dicabut. |
| PBI-21 Work Scheduling | Pemerintah menetapkan tanggal mulai, target selesai, dan pelaksana untuk laporan `gov_approved`. | Tanggal mulai tidak boleh di masa lalu; target selesai tidak boleh sebelum tanggal mulai. Satu laporan satu jadwal. Status menjadi `scheduled`, pelapor menerima notifikasi, dan jadwal tampil di feed. |
| PBI-22 Schedule Adjustment & Audit Log | Pemerintah mengubah tanggal jadwal dengan alasan wajib. Setiap perubahan dicatat: nilai lama, nilai baru, pelaku, waktu, alasan. | Tidak ada endpoint hapus jadwal (`405`). Catatan audit tidak bisa diubah atau dihapus dan bisa dibaca publik pada laporan tersebut. |

#### Integrasi, AI, dan Quality (task teknis, tanpa nomor PBI)

| Tiket | Perilaku | Kriteria penerimaan |
| --- | --- | --- |
| SCRUM-77 Integrasi Frontend: Laporan & Dashboard User | Layar statistik, edit, pembatalan, dan unduh PDF memakai `GET /me/report-stats`, `PUT /reports/{id}`, `POST /reports/{id}/cancel`, `GET /reports/{id}/pdf`. | Tidak ada lagi data dummy untuk peran User saat `VITE_USE_MOCK=false`. Error `409` dan `422` tampil sebagai pesan yang bisa dibaca. |
| SCRUM-78 Integrasi Frontend: Komunitas | Feed, like, pencarian, dan filter memakai `GET /feed` dan `PUT`/`DELETE /reports/{id}/like`. | Jumlah like di layar sama dengan `likes_count` dari API setelah dimuat ulang. Filter dan urutan diteruskan sebagai query. |
| SCRUM-79 Integrasi Frontend: Admin | Statistik, notifikasi, antrean, riwayat, detail, keputusan, dan penerusan memakai endpoint `/admin/*`. Laporan bisa diputuskan tanpa meninggalkan daftar antrean. | Laporan yang diputuskan hilang dari antrean tanpa memuat ulang halaman. Reject tanpa alasan atau catatan ditolak di form sebelum dikirim. Laporan yang sudah diputuskan Admin lain (`409`) tampil dengan status terbarunya. |
| SCRUM-80 Integrasi Frontend: Pemerintah | Dashboard, antrean, tanda tangan, jadwal, dan audit memakai endpoint `/gov/*`. | Tanda tangan dikirim sebagai PNG. Mengubah jadwal tanpa alasan ditolak. Riwayat perubahan jadwal tampil urut waktu. |
| SCRUM-81 Validator AI | `AiValidator` punya tiga implementasi: `ClaudeAiValidator` (bawaan), `GeminiAiValidator`, dan `RuleBasedAiValidator`, dipilih lewat `AI_VALIDATION_DRIVER`. Foto dan teks laporan dikirim dengan skema JSON keluaran, lalu dipetakan ke `AiValidationResult`. | Keluaran di luar skema dihitung sebagai percobaan gagal. Tanpa API key, aplikasi memakai `RuleBasedAiValidator`. Tes memakai `Http::fake()`, tidak memanggil layanan sungguhan. |
| SCRUM-93 Uji End-to-End Alur Lintas Peran | Skenario lengkap: laporan dari aplikasi sampai `scheduled`. | Skenario tertulis sebagai feature test lintas modul dan lolos di `php artisan test`. Bug yang ditemukan tercatat di Jira. |

#### Rekaman Panggilan (PBI-23 sampai PBI-34)

Kriteria penerimaan lengkap ada di tiket Jira masing-masing. Fitur ini semula untuk satu pemilik, lalu dibuka untuk semua Admin sebagai Hotline Pengaduan; tabel ini menulis keadaan sekarang.

| PBI | Jira | Isi |
| --- | --- | --- |
| PBI-23 Keputusan teknis & persiapan | SCRUM-98 | Perekam di HP, lingkup panggilan, billing Gemini, stack, masa simpan, dan cara login ditetapkan. |
| PBI-24 Perekaman otomatis & sinkron ke Google Drive | SCRUM-99 | Panggilan terekam dua arah di HP Android dan terunggah otomatis ke folder `Call_Recordings_Inbox`. |
| PBI-25 Kerangka aplikasi & login privat | SCRUM-100 | Modul berjalan bersama web, queue worker, dan scheduler; hanya akun Admin yang bisa membuka rekaman dan transkrip. |
| PBI-26 Deteksi rekaman baru di Google Drive | SCRUM-101 | Scheduler membaca `changes.list` tiap menit; setiap berkas diproses tepat satu kali. |
| PBI-27 Transkrip, ringkasan & action items dengan Gemini | SCRUM-102 | Satu request Gemini menghasilkan segmen pembicara, transkrip, ringkasan, tugas, dan kategori. |
| PBI-28 Antrean, retry & dead letter | SCRUM-103 | Status `pending` → `processing` → `done`/`failed`, coba ulang dengan jeda, dan proses ulang panggilan gagal. |
| PBI-29 Notifikasi Telegram saat rangkuman siap | SCRUM-104 | Diganti notifikasi di dalam aplikasi untuk semua Admin. |
| PBI-30 Feed panggilan & ringkasan | SCRUM-105 | Daftar panggilan berhalaman dengan filter kategori, status, dan tanggal. |
| PBI-31 Checklist action items | SCRUM-106 | Tindak lanjut bisa dicentang, dan tersimpan siapa yang menyelesaikannya serta kapan. |
| PBI-32 Transkrip percakapan & pencarian | SCRUM-107 | Transkrip per pembicara, tukar label Petugas/Penelepon, dan pencarian kata di semua transkrip. |
| PBI-33 Pemutar audio aman | SCRUM-108 | Audio dialirkan lewat endpoint yang wajib login dan mendukung seek. |
| PBI-34 Retensi & hapus permanen | SCRUM-109 | Data lama terhapus otomatis; hapus permanen ikut menghapus berkas di Drive dan Gemini. |

#### Hotline Pengaduan (HP-1 sampai HP-11)

Butir ini berasal dari rancangan awal dan belum punya tiket sendiri di Jira. Sisi backend dan layar Admin sudah berjalan lewat modul `CallTranscript`; yang tersisa adalah menyiapkan perekam di HP dan uji dengan telepon sungguhan (SCRUM-99). Tabel ini menulis perilaku yang berlaku sekarang.

| Kode | Perilaku backend | Kriteria penerimaan |
| --- | --- | --- |
| HP-1 Ingest Rekaman Hotline | Rekaman diambil dari folder Google Drive `Call_Recordings_Inbox`. Waktu panggilan, nomor, dan nama kontak dibaca dari nama berkas. | Berkas baru diproses setelah ukuran dan checksum-nya sama pada dua pengecekan, artinya unggahan sudah selesai. Nama yang tidak terbaca tetap diproses; bagian yang tidak dikenali dikosongkan. |
| HP-2 Idempotensi Berkas Duplikat | Tiap berkas Drive dikenali dari `drive_file_id` yang unik. | Perubahan yang dilaporkan Drive berkali-kali tidak membuat panggilan baru. |
| HP-3 Sinkronisasi Google Drive | Scheduler menjalankan `calls:poll-drive` tiap menit dan membaca `changes.list` sejak posisi terakhir. | Posisi terakhir disimpan di `call_sync_states`, jadi rekaman yang masuk saat server tidur diambil begitu server menyala. |
| HP-4 Transkrip & Diarization | Job mengirim audio ke Gemini dan menerima segmen percakapan: pembicara (`petugas` atau `penelepon`), waktu mulai dan selesai, dan teks. | Segmen tersimpan urut di `call_segments`. Label pembicara bisa ditukar bila terbalik. |
| HP-5 Ringkasan, Tindak Lanjut & Klasifikasi | Dalam request yang sama, Gemini mengembalikan judul, ringkasan berpoin, daftar tindak lanjut, kategori, dan usulan tagar. | `category` hanya `facility_report`, `information`, `complaint_other`, atau `not_relevant`. Usulan tagar hanya dari tabel `tags`. |
| HP-6 Retry & Status Pemrosesan | Status `pending` → `processing` → `done` atau `failed`. Satu percobaan dibatasi 10 menit, lalu diulang 3 kali dengan jeda 1, 5, dan 15 menit. | Setelah 4 kali gagal: `failed` dengan `error_message`. `POST /admin/calls/{id}/retry` hanya untuk `failed`, atau `pending` yang macet lebih dari 2 jam; selain itu `409`. |
| HP-7 Riwayat, Filter & Pencarian | `GET /admin/calls` berhalaman, dengan filter kategori, status, rentang tanggal, dan pencarian `q` di judul, ringkasan, dan transkrip. | Peran selain Admin: `403`. |
| HP-8 Detail: Transkrip & Pemutar Audio | `GET /admin/calls/{id}` mengembalikan ringkasan, tindak lanjut, dan segmen. Audio dialirkan dari `GET /admin/calls/{id}/audio`. | Audio mendukung header `Range` (`206`). Panggilan tidak ada: `404`. Audio yang sudah dihapus retensi: `410`. |
| HP-9 Checklist Tindak Lanjut | `PATCH /admin/calls/action-items/{id}` dengan `done` bernilai `true` atau `false`, dan mencatat siapa dan kapan. | Item tidak ada: `404`. Respons berisi status terbaru. |
| HP-10 Jadikan Laporan dari Panggilan | Admin membuat laporan dari panggilan `done`: judul, deskripsi, dan tagar diisi dari hasil Gemini dan boleh diubah. Laporan dibuat lewat `ReportCreator` dan langsung `admin_review`. | Tanpa titik peta maupun nama lokasi: `422`. Panggilan belum `done` atau sudah punya laporan: `409`. Riwayat status laporan mencatat sumber "hotline". |
| HP-11 Privasi & Retensi Rekaman | Job harian `calls:purge-expired` menghapus audio setelah `HOTLINE_AUDIO_RETENTION_DAYS` dan seluruh panggilan beserta transkripnya setelah `HOTLINE_TRANSCRIPT_RETENTION_DAYS` (bawaan masing-masing 90 hari). | Setelah audio dihapus, endpoint audio menjawab `410`. Nomor penelepon disamarkan di respons daftar (`+62812****5678`) dan tidak pernah disalin ke laporan. |

### Model data (ERD)

Model data terdiri dari 12 tabel domain dengan `reports` sebagai pusat (ditambah 4 tabel hotline, lihat [Tabel Hotline](#tabel-hotline)), ditambah tabel bawaan Laravel (`password_reset_tokens`, `jobs`, `failed_jobs`). JWT tidak memerlukan tabel token; blacklist-nya disimpan di Redis.

```mermaid
erDiagram
    users ||--o{ reports : "melaporkan"
    users ||--o{ report_likes : "menyukai"
    users ||--o{ notifications : "menerima"
    reports ||--|{ report_photos : "1-5 foto"
    reports ||--|{ report_tag : "1-5 tagar"
    tags ||--o{ report_tag : ""
    reports ||--o{ report_likes : ""
    reports ||--o{ ai_validations : "per revisi"
    reports ||--|{ report_status_histories : "riwayat"
    reports ||--o| gov_approvals : "disahkan"
    reports ||--o| schedules : "dijadwalkan"
    schedules ||--o{ schedule_changes : "audit log"

    users {
        bigint id PK
        string name
        string email UK
        string password
        string role
        string position
        string agency
        timestamp password_changed_at
    }
    reports {
        bigint id PK
        string code UK
        bigint reporter_id FK
        string title
        text description
        decimal latitude
        decimal longitude
        string location
        string status
        string criticality
        int revision
        int likes_count
    }
    report_photos {
        bigint id PK
        bigint report_id FK
        string path
        string mime
        int size
        int sort_order
    }
    tags {
        bigint id PK
        string name UK
    }
    report_tag {
        bigint report_id PK, FK
        bigint tag_id PK, FK
    }
    report_likes {
        bigint id PK
        bigint report_id FK
        bigint user_id FK
    }
    ai_validations {
        bigint id PK
        bigint report_id FK
        int revision
        string verdict
        float score
        string criticality
        json reasons
        string model
    }
    report_status_histories {
        bigint id PK
        bigint report_id FK
        string from_status
        string to_status
        bigint actor_id FK
        string reason_category
        text note
    }
    gov_approvals {
        bigint id PK
        bigint report_id FK, UK
        bigint signer_id FK
        string signer_name
        string signer_title
        string signature_path
        string document_hash
        timestamp signed_at
    }
    schedules {
        bigint id PK
        bigint report_id FK, UK
        date start_date
        date target_end_date
        string executor_name
        text note
        bigint created_by FK
    }
    schedule_changes {
        bigint id PK
        bigint schedule_id FK
        date old_start_date
        date old_target_end_date
        date new_start_date
        date new_target_end_date
        text reason
        bigint changed_by FK
    }
    notifications {
        uuid id PK
        string type
        string notifiable_type
        bigint notifiable_id
        json data
        timestamp read_at
    }
```

Tipe kolom di diagram bersifat indikatif; yang mengikat adalah migration. Relasi pelaku ke `users` (`actor_id`, `signer_id`, `created_by`, `changed_by`) tidak digambar agar garis tidak bersilangan; semuanya tercantum di tabel berikut.

| Tabel | Field | Catatan |
| --- | --- | --- |
| `users` | `id`, `name`, `email`, `password`, `role`, `position`, `agency`, `email_verified_at`, timestamps | `email` unik. `role`: `user`, `admin`, `government`. `position` dan `agency` hanya untuk akun pemerintah. Ditambah kolom password\_changed\_at: JWT yang terbit sebelum waktu ini ditolak, sehingga reset password mencabut semua sesi lama. |
| `reports` | `id`, `code`, `reporter_id`, `title`, `description`, `content_hash`, `latitude`, `longitude`, `location`, `status`, `criticality`, `revision`, `likes_count`, timestamps | `code` unik, format `GFR-YYYY-NNNNNN`. `content_hash` dipakai mengenali laporan kembar dari pelapor yang sama. `reporter_id` ke `users`. Indeks pada `status`, `reporter_id`, `likes_count`. `criticality` boleh kosong sebelum validasi AI. |
| `report_photos` | `id`, `report_id`, `path`, `mime`, `size`, `sort_order`, `created_at` | 1 sampai 5 baris per laporan. |
| `tags` | `id`, `name`, `created_at` | `name` unik, huruf kecil, tanpa tanda pagar. |
| `report_tag` | `report_id`, `tag_id` | Primary key gabungan. |
| `report_likes` | `id`, `report_id`, `user_id`, `created_at` | Unik pada (`report_id`, `user_id`). |
| `ai_validations` | `id`, `report_id`, `revision`, `verdict`, `score`, `criticality`, `reasons` (json), `model`, `created_at` | Satu baris per revisi laporan. `verdict`: `pass`, `flag`, `fail`. |
| `report_status_histories` | `id`, `report_id`, `from_status`, `to_status`, `actor_id`, `reason_category`, `note`, `created_at` | Hanya tambah, tidak pernah diubah. `actor_id` kosong berarti sistem. `reason_category` diisi saat reject. |
| `gov_approvals` | `id`, `report_id`, `signer_id`, `signer_name`, `signer_title`, `signature_path`, `document_hash`, `signed_at` | `report_id` unik. `document_hash` adalah SHA-256 dari PDF yang ditandatangani. |
| `schedules` | `id`, `report_id`, `start_date`, `target_end_date`, `executor_name`, `note`, `created_by`, timestamps | `report_id` unik. Tidak memakai soft delete dan tidak punya aksi hapus. |
| `schedule_changes` | `id`, `schedule_id`, `old_start_date`, `old_target_end_date`, `new_start_date`, `new_target_end_date`, `reason`, `changed_by`, `created_at` | Hanya tambah. Inilah audit log PBI-22. |
| `notifications` | `id` (uuid), `type`, `notifiable_type`, `notifiable_id`, `data` (json), `read_at`, timestamps | Tabel notifikasi bawaan Laravel. |

Nilai enum:

- `reports.status`: `ai_validation`, `admin_review`, `rejected`, `approved`, `forwarded`, `gov_approved`, `scheduled`, `cancelled`.
- `criticality`: `low`, `medium`, `high`.
- `reason_category`: `duplicate`, `unclear_evidence`, `not_public_facility`, `incomplete`, `other`.

#### Tabel Hotline

Dimiliki modul `CallTranscript`. Satu panggilan bisa menghasilkan paling banyak satu laporan.

```mermaid
erDiagram
    calls ||--o{ call_segments : "transkrip"
    calls ||--o{ call_action_items : "tindak lanjut"
    calls |o--o| reports : "dijadikan laporan"
    users ||--o{ calls : "membuat laporan dari"

    calls {
        bigint id PK
        string drive_file_id UK
        string file_name
        string phone_number
        string contact_name
        timestamp called_at
        int duration_seconds
        string status
        text error_message
        string audio_path
        timestamp audio_deleted_at
        string suggested_title
        text summary
        string category
        json suggested_tags
        bigint report_id FK, UK
        bigint converted_by FK
        timestamp processed_at
    }
    call_segments {
        bigint id PK
        bigint call_id FK
        int position
        string speaker
        int start_ms
        int end_ms
        text text
    }
    call_action_items {
        bigint id PK
        bigint call_id FK
        int position
        text description
        timestamp done_at
        bigint done_by FK
    }
```

| Tabel | Catatan |
| --- | --- |
| `calls` | `drive_file_id` unik (idempotensi HP-2). `report_id` unik dan boleh kosong. `md5_checksum`, `size_bytes`, `observed_at`, dan `stable_at` dipakai memastikan unggahan sudah selesai. `one_sided`, `me_speaker`, `me_confidence`, dan `speakers_swapped` dipakai untuk label pembicara. |
| `call_segments` | Urut menurut `position` per panggilan. |
| `call_action_items` | Belum selesai selama `done_at` kosong. `done_by` ke `users`. |
| `call_sync_states` | Posisi terakhir pembacaan perubahan Google Drive (`key`, `value`). |

Nilai enum hotline:

- `calls.status`: `pending`, `processing`, `done`, `failed`.
- `calls.category`: `facility_report` (kerusakan fasilitas umum), `information` (bertanya), `complaint_other` (keluhan di luar fasilitas), `not_relevant` (salah sambung atau iseng).
- Pembicara di respons API: `petugas`, `penelepon`.

### API contract

Semua endpoint berada di bawah `/api/v1` dan berformat JSON. Autentikasi memakai JWT di cookie httpOnly `access_token` yang dikirim otomatis oleh browser (`credentials: include`); frontend tidak pernah membaca atau menyimpan token. Endpoint bertanda publik tidak memerlukan cookie.

#### Konvensi

- Respons sukses dibungkus `data`; daftar berhalaman menambah `meta` (`current_page`, `per_page`, `total`, `last_page`).
- Respons error berisi `message`, dan untuk validasi ditambah `errors` per field (format bawaan FormRequest).
- Paginasi lewat `page` dan `per_page` (bawaan 20, maksimal 50).
- Waktu memakai ISO 8601 UTC; tanggal jadwal memakai `YYYY-MM-DD`.
- Unggah berkas memakai `multipart/form-data`. Edit laporan dengan berkas dikirim sebagai `POST` dengan `_method=PUT`.

| Kode | Arti |
| --- | --- |
| `200` / `201` | Berhasil / berhasil dibuat |
| `206` | Sebagian isi berkas (audio dengan header `Range`) |
| `401` | Cookie JWT tidak ada, tidak sah, atau kedaluwarsa |
| `403` | Peran atau kepemilikan tidak mengizinkan |
| `404` | Tidak ditemukan, atau tidak boleh diketahui keberadaannya |
| `405` | Metode tidak disediakan (misalnya hapus jadwal) |
| `409` | Aksi tidak sah untuk status saat ini |
| `410` | Berkas pernah ada tetapi sudah dihapus (audio lewat masa retensi) |
| `413` | Berkas terlalu besar |
| `422` | Validasi input gagal |
| `429` | Terlalu banyak permintaan |

#### Auth dan Notification

| Metode | Path | Akses | Fungsi | Body atau query utama |
| --- | --- | --- | --- | --- |
| POST | `/auth/register` | Publik | Registrasi warga | `name`, `email`, `password`, `password_confirmation` |
| POST | `/auth/login` | Publik | Login; memasang cookie `access_token` (httpOnly) dan `XSRF-TOKEN`, mengembalikan `user` | `email`, `password` |
| POST | `/auth/refresh` | Semua peran | Menukar JWT yang masih dalam masa refresh dengan yang baru; cookie diganti |  |
| POST | `/auth/logout` | Semua peran | Memasukkan JWT ke blacklist dan menghapus cookie |  |
| GET | `/auth/me` | Semua peran | Profil dan peran akun |  |
| POST | `/auth/forgot-password` | Publik | Mengirim tautan reset | `email` |
| POST | `/auth/reset-password` | Publik | Menetapkan password baru | `token`, `email`, `password`, `password_confirmation` |
| POST | `/admin/users` | Admin | Membuat akun admin atau pemerintah | `name`, `email`, `role`, `position`, `agency` |
| GET | `/notifications` | Semua peran | Daftar notifikasi milik sendiri | `unread` |
| GET | `/notifications/unread-count` | Semua peran | Jumlah belum dibaca |  |
| PATCH | `/notifications/{id}/read` | Semua peran | Tandai satu dibaca |  |
| PATCH | `/notifications/read-all` | Semua peran | Tandai semua dibaca |  |

#### Report, Community, dan Analytics (User)

| Metode | Path | Akses | Fungsi | Body atau query utama |
| --- | --- | --- | --- | --- |
| POST | `/reports` | User | Membuat laporan, status awal `ai_validation` | `title`, `description`, `latitude`, `longitude`, `location` (opsional), `photos[]`, `tags[]` |
| GET | `/reports/mine` | User | Laporan milik sendiri | `status` |
| GET | `/reports/{id}` | Pemilik, Admin, Pemerintah; User lain bila laporan ada di feed | Detail laporan |  |
| PUT | `/reports/{id}` | Pemilik | Edit laporan `rejected`, kembali ke `ai_validation` | sama dengan buat laporan |
| POST | `/reports/{id}/cancel` | Pemilik | Membatalkan laporan | `reason` (opsional) |
| GET | `/reports/{id}/history` | Sama dengan detail | Linimasa perubahan status |  |
| GET | `/reports/{id}/schedule` | Sama dengan detail | Jadwal dan catatan perubahannya |  |
| GET | `/reports/{id}/pdf` | Pemilik, Admin, Pemerintah | Unduh PDF laporan |  |
| GET | `/feed` | Semua peran | Feed komunitas | `q`, `status`, `criticality`, `tag`, `sort` (`likes` atau `newest`) |
| PUT | `/reports/{id}/like` | User | Memberi like (idempoten) |  |
| DELETE | `/reports/{id}/like` | User | Mencabut like |  |
| GET | `/tags` | Semua peran | Saran tagar kategori | `q` |
| GET | `/me/report-stats` | User | Statistik laporan pribadi |  |

#### Verification dan Analytics (Admin)

| Metode | Path | Akses | Fungsi | Body atau query utama |
| --- | --- | --- | --- | --- |
| GET | `/admin/stats` | Admin | Statistik masuk, disetujui, ditolak, dan rincian alasan | `from`, `to` |
| GET | `/admin/reports/queue` | Admin | Antrean aktif (`admin_review`) | `q` |
| GET | `/admin/reports/history` | Admin | Riwayat laporan yang sudah diputuskan | `q`, `decision`, `from`, `to` |
| GET | `/admin/reports/{id}` | Admin | Detail lengkap beserta hasil AI |  |
| POST | `/admin/reports/{id}/approve` | Admin | `admin_review` menjadi `approved` | `note` (opsional) |
| POST | `/admin/reports/{id}/reject` | Admin | `admin_review` menjadi `rejected` | `reason_category`, `note` |
| POST | `/admin/reports/{id}/forward` | Admin | `approved` menjadi `forwarded` |  |

#### Government (Pemerintah)

| Metode | Path | Akses | Fungsi | Body atau query utama |
| --- | --- | --- | --- | --- |
| GET | `/gov/reports` | Pemerintah | Semua laporan `forwarded`, `gov_approved`, `scheduled`, beserta jadwalnya | `q`, `status` |
| GET | `/gov/reports/queue` | Pemerintah | Laporan `forwarded` yang menunggu persetujuan | `q` |
| GET | `/gov/reports/{id}` | Pemerintah | Detail laporan |  |
| POST | `/gov/reports/{id}/approve` | Pemerintah | Menyetujui dan menandatangani, menjadi `gov_approved` | `signature` (PNG), `signer_name`, `signer_title` |
| POST | `/gov/reports/{id}/schedule` | Pemerintah | Membuat jadwal, menjadi `scheduled` | `start_date`, `target_end_date`, `executor_name`, `note` |
| PATCH | `/gov/reports/{id}/schedule` | Pemerintah | Mengubah tanggal jadwal, tercatat di audit | `start_date`, `target_end_date`, `reason` |
| GET | `/gov/schedules` | Pemerintah | Laporan terjadwal yang belum lewat target selesai, urut tanggal mulai |  |
| GET | `/gov/audit-log` | Pemerintah | Penetapan dan perubahan jadwal dari semua laporan, terbaru di atas |  |

#### Hotline

Semua endpoint khusus Admin.

| Metode | Path | Fungsi | Body atau query utama |
| --- | --- | --- | --- |
| GET | `/admin/calls` | Riwayat panggilan berhalaman | `q`, `category`, `status`, `from`, `to` |
| GET | `/admin/calls/{id}` | Detail: ringkasan, tindak lanjut, segmen transkrip |  |
| GET | `/admin/calls/{id}/audio` | Mengalirkan audio, mendukung `Range` |  |
| PATCH | `/admin/calls/{id}/speakers` | Menukar label Petugas dan Penelepon |  |
| POST | `/admin/calls/{id}/retry` | Memproses ulang panggilan `failed` |  |
| POST | `/admin/calls/{id}/report` | Membuat laporan dari panggilan, langsung `admin_review`; wajib ada titik peta atau `location` | `title`, `description`, `tags[]`, `latitude`, `longitude`, `location` |
| DELETE | `/admin/calls/{id}` | Menghapus permanen panggilan, transkrip, dan rekamannya |  |
| GET | `/admin/calls/action-items` | Tindak lanjut yang belum selesai, dari panggilan terbaru |  |
| PATCH | `/admin/calls/action-items/{id}` | Menandai tindak lanjut selesai atau belum | `done` |

#### Bentuk objek utama

Objek laporan, dipakai di detail dan sebagai item daftar (daftar tidak memuat `description` dan `photos` selain yang pertama):

```json
{
  "data": {
    "id": 123,
    "code": "GFR-2026-000123",
    "title": "Lampu jalan mati di Jl. Darmo",
    "description": "Tiga lampu mati sejak dua minggu.",
    "latitude": -7.2913,
    "longitude": 112.7398,
    "location": "Jl. Raya Darmo, Surabaya",
    "status": "admin_review",
    "criticality": "medium",
    "revision": 1,
    "tags": ["lampujalan", "penerangan"],
    "photos": [{ "id": 9, "url": "https://.../photos/9.jpg" }],
    "likes_count": 42,
    "liked_by_me": true,
    "reporter": { "id": 7, "name": "Budi" },
    "schedule": null,
    "created_at": "2026-11-12T03:10:00Z",
    "updated_at": "2026-11-12T03:11:05Z"
  }
}
```

Error validasi (`422`) dan error transisi status (`409`):

```json
{
  "message": "The title field is required.",
  "errors": { "title": ["The title field is required."] }
}
```

```json
{
  "message": "Laporan berstatus gov_approved tidak bisa dibatalkan.",
  "code": "invalid_status_transition",
  "current_status": "gov_approved"
}
```

Objek panggilan di detail (`GET /admin/calls/{id}`), dipersingkat. Daftar tidak memuat `segments` dan `action_items`, menyamarkan nomor telepon, dan berisi `excerpt` (potongan ringkasan) serta `match` (baris transkrip yang cocok dengan `q`).

```json
{
  "data": {
    "id": 58,
    "suggested_title": "Lampu jalan padam di Jl. Kertajaya",
    "phone_number": "+6281234565678",
    "called_at": "2026-11-29T02:15:00+00:00",
    "duration_seconds": 184,
    "status": "done",
    "category": "facility_report",
    "suggested_tags": ["penerangan_jalan"],
    "summary": "- Tiga lampu padam sejak Senin.\n- Penelepon khawatir rawan kecelakaan malam hari.",
    "audio_available": true,
    "report_id": null,
    "report": null,
    "action_items": [
      { "id": 301, "description": "Teruskan ke dinas PU untuk pengecekan", "done": false, "done_at": null, "done_by": null }
    ],
    "segments": [
      { "id": 901, "speaker": "petugas", "start_ms": 0, "end_ms": 4200, "text": "Hotline GovFac, ada yang bisa dibantu?" },
      { "id": 902, "speaker": "penelepon", "start_ms": 4500, "end_ms": 11800, "text": "Lampu jalan di Kertajaya mati semua, Pak." }
    ]
  }
}
```

### Validasi AI

Validasi AI berjalan sebagai job antrean setelah laporan dibuat atau diedit, dan hasilnya menentukan apakah laporan masuk antrean admin atau dikembalikan ke pelapor.

**Yang diperiksa**

- Foto memang menunjukkan fasilitas umum atau infrastruktur, dan kerusakannya terlihat.
- Judul, deskripsi, dan tagar sesuai dengan isi foto.
- Laporan bukan spam, tidak memuat konten tidak pantas, dan bukan duplikat persis dari laporan aktif milik pelapor yang sama.

**Keluaran** (disimpan di `ai_validations`)

| Field | Isi |
| --- | --- |
| `verdict` | `pass` (layak), `flag` (ragu, admin perlu teliti), `fail` (tidak layak) |
| `score` | Tingkat keyakinan 0 sampai 1 |
| `criticality` | `low`, `medium`, atau `high`; disalin ke `reports.criticality` |
| `reasons` | Daftar alasan singkat, ditampilkan ke admin dan, bila `fail`, ke pelapor |

**Perilaku**

- Foto buatan AI (terlihat dari tulisan, label, logo, ciri gambar, atau penanda di berkasnya) selalu menghasilkan `fail`. Foto yang baru sekadar diragukan atau diambil dari internet paling baik `flag`.
- `pass` dan `flag` memindahkan laporan ke `admin_review`; `fail` memindahkannya ke `rejected` dengan pelaku sistem.
- Job dicoba ulang maksimal 3 kali. Jika tetap gagal atau melewati 60 detik, laporan diteruskan ke `admin_review` dengan verdict `flag` dan alasan "validasi AI tidak tersedia", sehingga laporan tidak pernah tertahan.
- Penyedia AI dibungkus interface `AiValidator` di modul AiValidation, sehingga bisa diganti tanpa menyentuh modul lain dan bisa dipalsukan saat pengujian.

**Penyedia: Claude (SCRUM-81)**

`ClaudeAiValidator` menjadi bawaan:

1. Foto laporan (maksimal 5) dikirim bersama judul, deskripsi, dan tagar, plus instruksi berisi kriteria di atas.
2. Jawaban diminta dalam bentuk JSON terstruktur, lalu divalidasi ulang di backend sebelum dipetakan ke `AiValidationResult`. `model` diisi nama model yang dipakai.
3. Alasannya disiarkan lewat WebSocket (Laravel Reverb) selagi ditulis, sehingga pelapor melihat prosesnya langsung.

Bentuk hasil dasarnya sama untuk semua penyedia:

```json
{
  "type": "object",
  "properties": {
    "verdict": { "type": "string", "enum": ["pass", "flag", "fail"] },
    "score": { "type": "number" },
    "criticality": { "type": "string", "enum": ["low", "medium", "high"] },
    "reasons": { "type": "array", "items": { "type": "string" }, "maxItems": 5 }
  },
  "required": ["verdict", "score", "criticality", "reasons"]
}
```

Konfigurasi lewat `.env`: `AI_VALIDATION_DRIVER` (`claude`, `gemini`, atau `rule_based`), `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL`, dan `ANTHROPIC_TIMEOUT` (bawaan 20 detik). Bila API key penyedia yang dipilih kosong, aplikasi memakai `RuleBasedAiValidator` yang hanya memeriksa teks, sehingga pengembangan lokal dan tes tidak butuh key.

### Hotline Pengaduan

Warga yang tidak memakai aplikasi bisa melapor dengan menelepon nomor hotline yang dipegang admin. Rekaman diproses tanpa unggah manual, dan admin memutuskan apakah panggilan dijadikan laporan. Cara menyiapkan Google Drive, Gemini, dan ponselnya ada di [CALL-TRANSCRIPT.md](backend/docs/CALL-TRANSCRIPT.md).

```mermaid
flowchart LR
    subgraph HP[HP hotline]
        rekam["Cube ACR merekam<br/>panggilan dua arah"]
    end
    subgraph GD[Google Drive]
        inbox["Call_Recordings_Inbox"]
    end
    subgraph BE[Backend]
        poll["Scheduler, tiap menit<br/><small>pending</small>"]
        job["Job ProcessCall<br/><small>processing</small>"]
        gemini["Gemini<br/><small>transkrip, ringkasan, kategori</small>"]
        done(["Panggilan siap<br/><small>done</small>"])
    end
    subgraph A[Admin]
        tinjau["Dengar dan baca"]
        laporan["Jadikan laporan<br/><small>admin_review</small>"]
    end

    rekam --> inbox --> poll --> job --> gemini --> done --> tinjau
    tinjau -- "facility_report" --> laporan
```

**Nama berkas.** Waktu, nomor, dan nama kontak dibaca dari nama berkas, misalnya `2026-11-29_19-30_+6281234567890.m4a`. Waktu dibaca sebagai zona `Asia/Jakarta`. Format yang tidak didukung adalah AMR dan 3GP, jadi perekam diatur menyimpan M4A.

**Pemrosesan.** Satu job `ProcessCall` di antrean `calls` mengunggah audio ke Gemini dan meminta semua hasilnya dalam satu jawaban JSON. Setelah `done`, event `CallProcessed` membuat notifikasi untuk semua admin.

**Billing.** Audio hanya dikirim bila `GEMINI_PAID_TIER=true`, atau `GEMINI_ALLOW_FREE_TIER=true` untuk uji coba dan demo. Sebelum merekam penelepon sungguhan, pakai key berbayar agar data tidak dipakai untuk pelatihan model.

**Retensi.** Job harian menghapus audio di Drive dan salinannya, lalu seluruh panggilan beserta transkripnya, sesuai masa simpan di HP-11. Laporan yang sudah dibuat dari panggilan tidak ikut terhapus.

**Pengembangan lokal.** Tes memalsukan Drive dan Gemini, jadi tidak butuh kredensial. Di mode demo frontend (`VITE_USE_MOCK=true`), halaman Hotline tetap memanggil API asli.

### Kebutuhan non-fungsional

| Area | Kebutuhan |
| --- | --- |
| Keamanan | Password di-hash dengan bcrypt atau Argon2. Access token JWT berlaku 15 menit dan bisa diperbarui sampai 7 hari; token yang di-logout masuk blacklist di Redis. Cookie bersifat httpOnly, Secure, dan SameSite=Lax. Permintaan yang mengubah data wajib membawa header X-XSRF-TOKEN. CORS hanya mengizinkan origin frontend, dengan credentials. Login dan lupa password dibatasi 5 percobaan per menit per IP. |
| Otorisasi | Setiap route memakai middleware peran, dan setiap aksi pada objek memakai Policy. Tidak ada pemeriksaan peran di dalam Controller. |
| Privasi | Email dan data kontak pelapor tidak pernah muncul di feed atau di respons untuk User lain. |
| Berkas | Foto dan tanda tangan diperiksa tipe MIME aslinya, disimpan dengan nama acak, dan diakses lewat URL bertanda tangan untuk berkas non-publik. |
| Performa | Endpoint daftar menjawab di bawah 500 ms untuk 10.000 laporan. Pembuatan PDF dan validasi AI berjalan di antrean, bukan di request. |
| Integritas | Transisi status dan penulisan riwayat berada dalam satu transaksi basis data. `report_status_histories` dan `schedule_changes` hanya bisa ditambah. |
| Pengujian | Setiap modul punya feature test untuk endpoint-nya dan unit test untuk Service. Transisi status diuji lengkap, termasuk yang harus ditolak. |
| Dokumentasi | API contract dijaga sebagai berkas OpenAPI di repositori dan diperbarui bersama perubahan endpoint. |
| Lingkungan | Seluruh layanan berjalan dengan satu perintah `docker compose up`; konfigurasi lewat `.env`, tanpa rahasia di dalam image. |
| Idempotensi | Rekaman dikenali dari ID berkasnya di Google Drive, jadi perubahan yang dilaporkan berulang tidak membuat panggilan ganda. |
| Berkas audio | Audio diunduh dari Google Drive oleh worker, bukan diunggah lewat API, lalu dialirkan saat diputar dengan dukungan `Range`. |
| Privasi rekaman | Penelepon diberi tahu di awal panggilan bahwa panggilan direkam dan diproses otomatis. Audio dan transkrip hanya bisa diakses Admin. Nomor penelepon disamarkan di daftar. Audio dihapus otomatis setelah masa retensi. Rekaman dikirim ke Gemini, layanan pihak ketiga; pakai API key berbayar agar data tidak dipakai untuk pelatihan model. |
| Ketahanan AI | Claude atau Gemini gagal atau lambat tidak pernah menahan alur: validasi laporan jatuh ke verdict `flag`, panggilan jatuh ke `failed` dan bisa diproses ulang. Seluruh tes memakai fake, tidak memanggil layanan AI. |

### Pertanyaan terbuka

Hal berikut belum ditetapkan di backlog; dokumen ini memakai asumsi yang tertulis sampai ada keputusan.

- [x] **Lokasi laporan.** Diputuskan: titik peta wajib di formulir, nama lokasi opsional. Laporan dari hotline cukup salah satunya.
- [ ] **Wewenang AI.** Asumsi: verdict `fail` langsung menolak laporan. Alternatifnya AI hanya memberi label dan semua keputusan tetap di admin.
- [ ] **Sumber criticality.** Asumsi: ditentukan AI. Apakah admin boleh mengubahnya?
- [x] **Penyedia AI.** Diputuskan: Claude untuk validasi laporan dan Gemini untuk transkrip hotline.
- [ ] **Nomor hotline.** HP dan nomor siapa yang dipakai untuk hotline, dan siapa yang memegangnya?
- [ ] **Masa retensi audio.** Asumsi 90 hari. Perlu disesuaikan dengan kebijakan instansi?
- [ ] **Validasi AI untuk laporan dari hotline.** Asumsi: dilewati karena admin sudah mendengarkan panggilannya. Atau tetap divalidasi AI seperti laporan dari aplikasi?
- [ ] **Pelapor laporan dari hotline.** Asumsi: tercatat atas nama admin yang membuat, dan penelepon tidak menerima notifikasi karena tidak punya akun. Perlu kabar balik lewat SMS atau WhatsApp?
- [ ] **Basis data.** Asumsi PostgreSQL 16; MySQL 8 juga didukung Laravel bila tim lebih terbiasa.
- [ ] **PBI-19.** Tidak ada user story untuk Verified Reports Dashboard. Asumsi: antrean laporan yang menunggu persetujuan pemerintah.
- [ ] **Tanda tangan digital.** Asumsi: gambar tanda tangan ditambah hash dokumen. Apakah perlu tanda tangan elektronik tersertifikasi?
- [ ] **Penolakan oleh pemerintah.** Backlog tidak menyediakan jalur bagi pemerintah untuk menolak laporan yang diteruskan. Perlu ditambah?
- [ ] **Pembagian dinas.** Asumsi: semua akun pemerintah melihat semua laporan yang diteruskan. Apakah laporan perlu diarahkan ke dinas tertentu?
- [ ] **Notifikasi.** Asumsi: hanya di dalam aplikasi dan diambil lewat polling. Perlu email atau push real-time?
- [ ] **Status selesai.** Alur berhenti di `scheduled`. Apakah perlu status pengerjaan selesai di sprint berikutnya?
- [ ] **Prioritas.** PBI-4, 7, 10, 13, dan 18 belum punya prioritas di backlog.
