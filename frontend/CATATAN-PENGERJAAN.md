# Catatan Pengerjaan Frontend Benahi

Ringkasan pekerjaan frontend sampai 8 Desember 2026: apa yang sudah selesai, apa yang belum, keputusan yang diambil, dan permintaan pemilik proyek selama pengerjaan. Ditulis untuk melanjutkan pekerjaan di alat lain (Antigravity) tanpa kehilangan konteks.

Branch: `feature/frontend-landing-page`, commit terakhir `b75a2af`. PR: [lidxgoesgiri/GovFac-Report#42](https://github.com/lidxgoesgiri/GovFac-Report/pull/42) (masih terbuka, judulnya masih soal landing page padahal isinya sudah jauh lebih luas).

---

## 1. Cara mulai

### Membuka branch ini

Branch ini sebelumnya dikerjakan di worktree `C:\projects\GovFac-Report\.claude\worktrees\strange-payne-2138b1`. Selama worktree itu ada, branch ini **tidak bisa** di-checkout di folder utama. Setelah sesi lama ditutup, di folder `C:\projects\GovFac-Report`:

```powershell
git worktree remove .claude/worktrees/strange-payne-2138b1
git fetch origin
git switch feature/frontend-landing-page
```

Folder utama sekarang ada di branch `docs/catatan-gap-hotline` dengan berkas belum di-commit `backend/docs/GAP-HOTLINE.md` (milik pekerjaan lain, jangan dihapus; ikut terbawa saat pindah branch).

### Menjalankan

| Bagian | Perintah | Catatan |
|---|---|---|
| Backend | `cd backend; docker compose up -d` | API di `http://localhost:8000/api/v1`. Artisan, composer, dan tes **selalu** lewat `docker compose exec -T app ...` (PHP di mesin tidak punya ext-sodium). |
| Frontend mode API | `cd frontend; npm.cmd run dev` | PowerShell memblokir `npm.ps1`, jadi pakai `npm.cmd`. Butuh `frontend/.env` berisi `VITE_USE_MOCK=false` dan `VITE_API_BASE_URL=http://localhost:8000/api/v1` (berkas ini di-gitignore; salin dari `.env.example` atau folder utama). |
| Frontend mode demo | `VITE_USE_MOCK=true` | Semua data dari `src/services/mock.js`, tanpa backend. Akun demo ada di `users` pada berkas itu, dan halaman login punya tombol pengisi otomatis "Masyarakat", "Admin", "Pemerintah". |
| Build | `npm.cmd run build` | Selalu lolos. Ada peringatan bundle > 500 KB (lihat bagian Belum). |

### Kondisi database dev (per 8 Des)

- Hanya ada akun peran `user`. **Belum ada akun Admin dan Pemerintah**, jadi alur Admin/Pemerintah belum pernah dicoba sambil login di API asli.
- Ada 3 laporan (id 4, 5, 6), semuanya tertahan di `ai_validation`. Tidak ada job di antrean atau di failed jobs. Penyebabnya belum diselidiki.
- Validator AI yang terpasang `RuleBasedAiValidator` (Gemini belum ada).

---

## 2. Aturan dan preferensi pemilik proyek

Wajib dipatuhi:

- **Kontributor hanya pemilik akun.** Jangan menambah `Co-Authored-By` untuk AI di commit, dan jangan menambah atribusi "Generated with ..." di PR.
- **Jangan ada kata "claude"** (atau nama alat AI) di nama branch, judul, atau isi PR. Branch mengikuti pola `feature/...`.
- **Commit dan push hanya bila diminta.**
- Jangan pernah mengetik password akun milik pemilik. Akun uji lokal boleh, datanya dicatat di berkas seed, bukan di chat.
- Aturan tim backend ada di `backend/docs/ATURAN-TIM.md`: berkas bersama (`composer.*`, `config/*`, `bootstrap/*`, `app/Modules/Shared/*`, dan lainnya) hanya diubah Dev A; modul backend dipegang developer masing-masing. Pemilik belum menyatakan dirinya Dev A, B, C, atau D, jadi **jangan mengubah backend** tanpa bertanya.
- Bahasa percakapan dan teks antarmuka: Bahasa Indonesia.
- Desain mengikuti aturan "antislop" (mode during): setiap teknik visual harus punya alasan, hindari pola UI generik buatan AI, cek keadaan kosong, loading, error, keyboard, dan kontras.
- `gh` CLI terpasang dan login. PR dibuat ke `lidxgoesgiri/GovFac-Report`.

---

## 3. Peta kode frontend

- `src/services/index.js`: satu-satunya pintu data untuk halaman. `USE_MOCK` memilih `api.js` (backend asli) atau `mock.js` (demo). **Kedua berkas harus mengembalikan bentuk data yang sama.** Tidak ada lagi fitur yang hanya mock, kecuali di mode demo itu sendiri.
- `src/services/api.js`: adaptor respons backend ke bentuk halaman (`toReport`, `toSchedule`, `toAi`, `toMeta`, dan lainnya).
- `src/services/mock.js`: data demo di memori. Aturan status mengikuti backend (aksi pada status yang salah dijawab 409). Data hilang saat halaman dimuat ulang penuh.
- `src/pages/Community.jsx`: feed Komunitas dan halaman detail postingan.
- `src/pages/ReportDetail.jsx`: detail laporan untuk semua peran (aksi tampil sesuai peran dan status). Juga mengekspor `ScheduleChanges`.
- `src/pages/AdminPages.jsx`, `GovPages.jsx`, `UserPages.jsx`, `Landing.jsx`, `Auth.jsx`, `CallPages.jsx`.
- `src/layouts/Layout.jsx`: kerangka setelah login (sidebar, tab bawah HP, tombol tema).
- `src/components/ui.jsx`: komponen bersama (`Card`, `Field`, `StatusBadge`, `StatusPipeline`, `BrandMark`, dan lainnya).
- `src/index.css`: token warna Tailwind 4 (`@theme`) dan nilai mode gelap (`.dark`).
- `src/constants.js`: label status, warna badge, `CRITICALITY_*`, `EDITABLE`, `CANCELLABLE`, `PIPELINE`.
- `frontend/CATATAN-LANDING.md`: catatan khusus halaman depan.

---

## 4. Yang sudah selesai

### Halaman depan dan merek
- Landing page (`/`) dengan mosaik foto fasilitas umum di hero, alur cerita: masalah, siapa kami, mengapa kami, cara kerja, peran, ajakan, footer. Komponen diadaptasi dari Watermelon UI.
- Nama aplikasi diganti menjadi **Benahi**. Logo PNG dan SVG di `public/brand/`, komponen `BrandMark`, favicon, apple-touch icon, theme-color `#1B7A46`.

### Warga
- Setelah login warga langsung ke **Komunitas**, bukan dashboard. Urutan menu: Komunitas, Buat laporan, Laporan saya, Ringkasan.
- Feed bergaya postingan Instagram: inisial dan nama pelapor, waktu relatif, status, foto besar, tombol **Dukung** (like), jumlah pendukung, judul sebagai keterangan, tag, jadwal.
- Urutan bawaan **dukungan terbanyak** (pilihan "Terbaru" tetap ada). Tiga teratas di halaman pertama diberi tanda "#1/#2/#3 paling didukung".
- Label **tingkat urgensi** (tinggi merah, sedang kuning, rendah abu) di foto, dan saringan urgensi. Saringan tag dan pencarian juga ada.
- Halaman detail `/user/community/:id`: galeri foto dengan tombol geser, deskripsi, kode, tanggal, urgensi, "Tahap X dari 6", jadwal dan pelaksana, riwayat perubahan jadwal, dukungan, **Tahap penanganan** (linimasa 6 tahap), dan **Perjalanan laporan**.
- Edit laporan yang **ditolak** (PBI-8) dan **pembatalan** dengan alasan opsional (PBI-9) memakai API asli. Statistik Ringkasan dari `GET /me/report-stats`.
- Unggah foto saat membuat laporan sudah jalan ke backend; foto tampil lewat URL bertanda tangan 15 menit.

### Admin
- Dashboard dari `GET /admin/stats` dengan **rentang tanggal**, rincian alasan penolakan, dan antrean.
- Antrean review (`/admin/reports/queue`) berhalaman. Detail laporan dari `GET /admin/reports/{id}` dengan **hasil validasi AI**.
- Setujui, tolak (kategori dan catatan minimal 10 karakter), teruskan ke Pemerintah. Riwayat keputusan menandai laporan yang disetujui tetapi belum diteruskan.
- Badge jumlah antrean di menu.

### Pemerintah
- Dashboard, antrean pengesahan, pengesahan dengan **tanda tangan digital** (dikirim sebagai PNG).
- Penjadwalan: jadwal baru (mulai, target selesai, pelaksana, catatan) dan **geser jadwal** dengan alasan wajib. Jadwal tidak bisa dihapus.
- **Audit log** disusun dari jadwal tiap laporan: kapan ditetapkan (dengan tanggal awal) dan setiap pergeseran.

### Tampilan
- **Mode gelap jadi bawaan** area setelah login, dengan tombol matahari/bulan untuk mode terang. Pilihan disimpan di `localStorage` (`benahi-theme`). Halaman depan dan login selalu terang.
- Data demo diberi foto Unsplash (sama dengan yang dipakai halaman depan) dan tingkat urgensi.

### Sudah diverifikasi
- Mode demo: alur warga (dukung, sortir, saring, detail), Admin (setujui, tolak, teruskan, rentang tanggal, kartu AI), Pemerintah (sahkan, jadwalkan, geser, audit log), edit laporan ditolak, pembatalan, di layar HP dan desktop, terang dan gelap.
- Backend asli: semua endpoint yang dipanggil frontend ada (dijawab 401 tanpa login, bukan 404).

---

## 5. Keputusan desain yang perlu diketahui

- **Mendukung laporan sendiri dimatikan di UI**, walaupun backend mengizinkannya. Bisa dibalik kalau pemilik mau.
- Status dukungan di halaman detail dibawa dari feed lewat state navigasi. Bila detail dibuka langsung, tombol mulai dari "Dukung"; aman karena dukungan idempoten di backend.
- Edit laporan dikirim sebagai `POST /reports/{id}` dengan `_method=PUT` (PHP tidak membaca berkas pada PUT multipart; tes backend juga memakai cara ini).
- Admin hanya punya antrean `admin_review` (tidak ada daftar semua laporan di backend). Laporan yang disetujui dibuka dari Riwayat keputusan untuk diteruskan.
- Daftar laporan Pemerintah tidak memuat jadwal, jadi jadwal diambil per laporan (maksimal 50 per halaman).
- Kotak tanda tangan tetap terang di mode gelap agar tinta terlihat dan PNG tetap normal.
- Mode gelap memakai token: `bg-white` di area dashboard diganti `bg-surface`, dan `.dark` di `index.css` menimpa nilai token. Teks hijau dan merah diterangkan khusus di mode gelap.

---

## 6. Yang belum

### Frontend (bisa dikerjakan langsung)
- [x] Saringan **status** di feed Komunitas (PBI-12; backend sudah mendukung `status`).
- [x] **Memecah bundle** (lazy load halaman Admin, Pemerintah, transkrip, dan halaman lain) untuk menghilangkan peringatan > 500 KB.
- [x] Ringkas tiga saringan di HP menjadi satu tombol "Saring".
- [x] Foto demo "Lampu jalan padam" memakai foto lampu menyala; diganti ke foto lampu jalan rusak.
- [x] Laporan baru di mode demo belum diberi tingkat urgensi (sekarang mengikuti aturan `RuleBasedAiValidator`).
- [ ] Judul dan deskripsi PR #42 perlu diperbarui (sekarang mencakup dashboard, komunitas, API, dan mode gelap), atau dipecah jadi PR baru.

### Perlu izin pemilik dulu
- [ ] Membuat akun uji Admin dan Pemerintah di database lokal, lalu menguji alur lengkap di API asli.
- [ ] Menyelidiki kenapa laporan tertahan di `ai_validation` (cek worker antrean di Docker, hanya membaca).

### Backend (urusan tim backend, jangan dikerjakan tanpa izin)
- [ ] **SCRUM-81** validator AI Gemini (`GeminiAiValidator`). Butuh `GEMINI_API_KEY` yang diisi pemilik sendiri.
- [ ] **HP-1 s.d. HP-11** Hotline Pengaduan untuk Admin (rancangan, belum masuk backlog): `POST /calls/ingest` dengan `X-API-KEY`, endpoint `/admin/calls/*`, dan **HP-10** "Jadikan laporan dari panggilan". Modul `CallTranscript` yang ada masih dashboard pribadi satu pemilik. Rincian kekurangannya ada di `backend/docs/GAP-HOTLINE.md` (branch `docs/catatan-gap-hotline`).
- [ ] **SCRUM-93** uji end-to-end lintas peran.
- [ ] Deploy (SCRUM-60 s.d. SCRUM-71), masih backlog.

### Pertanyaan PRD yang masih terbuka (README.md)
- Field **lokasi** laporan (alamat atau titik peta) belum ada di formulir.
- PBI-19 belum punya user story; PBI-4, 7, 10, 13, 18 belum punya prioritas.

---

## 7. Riwayat permintaan pemilik (urut waktu)

1. Membuat landing page bergaya referensi dengan mosaik foto fasilitas umum (rusak dan bersih) di kanan hero; seluruh situs diwarnai foto.
2. Commit, push, tambah footer, buat PR (kontributor hanya pemilik).
3. Merapikan copywriting dan alur: masalah dulu, siapa kami, mengapa kami jadi solusi.
4. Mencatat sisa pekerjaan landing di md, lalu memilih nama aplikasi: **Benahi**.
5. Membuat logo PNG, lalu memasangnya.
6. Menjalankan aplikasi dan merangkum fitur yang ada.
7. Mengganti beranda warga: **Komunitas harus muncul pertama setelah login** supaya warga bisa mendukung (like/"nge-up") laporan; lalu menyambungkan layar Admin dan Pemerintah ke API asli.
8. Bertanya apakah laporan sudah bisa unggah foto (sudah).
9. Menghapus tombol "Buat laporan" di atas feed, membuat laporan dengan dukungan terbanyak berada paling atas, dan membuat detail tiap laporan dengan referensi postingan Instagram (siapa pengirimnya, dan lainnya).
10. Menampilkan level laporan (tingkat urgensi dan tahapan status), dan menjadikan dashboard **mode gelap secara bawaan**.
11. Memberi foto pada data demo, diambil dari web.
12. Membandingkan PRD dengan kode, lalu mengerjakan kekurangan frontend SCRUM-77, SCRUM-79, SCRUM-80.
13. Commit dan push, lalu pindah ke Antigravity dengan catatan ini.

---

## 8. Prompt pembuka untuk Antigravity

```text
Kamu melanjutkan pengerjaan frontend proyek GovFac-Report (nama aplikasi: Benahi), aplikasi pelaporan kerusakan fasilitas umum. Repo: C:\projects\GovFac-Report. Branch kerja: feature/frontend-landing-page.

Sebelum mengubah apa pun, baca berurutan:
1. frontend/CATATAN-PENGERJAAN.md (konteks lengkap: yang sudah, yang belum, keputusan, aturan pemilik)
2. CLAUDE.md, backend/AGENTS.md, dan backend/docs/ATURAN-TIM.md (aturan tim)
3. README.md bagian PRD (daftar PBI-1 sampai PBI-34 dan tiket SCRUM)
4. frontend/src/services/index.js, api.js, mock.js (pola data: api.js dan mock.js harus mengembalikan bentuk yang sama)

Aturan wajib:
- Jangan menambah Co-Authored-By atau atribusi AI apa pun di commit dan PR; jangan memakai nama alat AI di nama branch atau PR.
- Commit dan push hanya bila saya minta.
- Jangan mengubah folder backend/ tanpa bertanya; modulnya dipegang developer lain.
- Perintah backend lewat `docker compose exec -T app ...` dari folder backend/. Frontend pakai `npm.cmd`, bukan `npm`.
- Bahasa Indonesia untuk percakapan dan teks antarmuka.
- Jangan pernah mengetik password akun saya.

Setelah membaca, rangkum singkat pemahamanmu (kondisi sekarang dan daftar "Yang belum" di bagian 6), lalu tanyakan saya mau mulai dari mana. Jangan mulai mengubah kode sebelum saya menjawab.
```
