# Call Transcript

Dashboard pribadi untuk rekaman telepon Android. Ponsel mengunggah rekaman ke Google Drive, lalu Gemini mentranskrip dan meringkasnya, dan hasilnya bisa dibaca, dicari, dan diputar di frontend GovFac. Hanya akun GovFac dengan ID `OWNER_USER_ID` yang bisa membukanya, apa pun perannya.

Bagian dari backend GovFac sebagai modul `app/Modules/CallTranscript` (Controller, Service, Repository, Model seperti modul lain). Halamannya ada di frontend: `/calls`, `/calls/:id`, dan `/calls/action-items`. Backlog: epic `[Call Transcript]` di Jira PPL, PBI-23 sampai PBI-34.

```
Ponsel (Cube ACR) -> Drive: Call_Recordings_Inbox -> scheduler (changes.list tiap menit)
  -> antrean calls: unduh audio -> Gemini Files API -> transkrip, ringkasan, action items
  -> frontend /calls + notifikasi Telegram "Rangkuman siap"
```

## Menjalankan

Semua perintah dijalankan dari folder `backend/`. Ikuti dulu langkah biasa di [README backend](../README.md), lalu:

```bash
mkdir -p secrets            # taruh kunci service account di secrets/google-service-account.json
docker compose up -d        # menyalakan juga calls-worker dan scheduler
```

Layanan tambahan untuk modul ini:

| Layanan | Fungsi |
| --- | --- |
| `calls-worker` | Memproses rekaman di antrean `calls` (koneksi `redis-calls`), maksimal 4 percobaan dengan jeda 1, 5, dan 15 menit, timeout 10 menit |
| `scheduler` | Cek Drive tiap menit (`calls:poll-drive`), hapus data kedaluwarsa tiap hari pukul 02.00 WIB (`calls:purge-expired`) |

Tes memakai SQLite in-memory dan memalsukan Drive, Gemini, dan Telegram:

```bash
docker compose exec app php artisan test app/Modules/CallTranscript
```

## API

Semua di bawah `/api/v1`, wajib login (`auth:api`). Selain `calls/access`, akun yang bukan pemilik mendapat 403.

| Method | Path | Isi |
| --- | --- | --- |
| GET | `calls/access` | `{ "data": { "owner": true } }`, untuk menampilkan menu |
| GET | `calls` | Feed berhalaman; query `q`, `tag`, `status`, `per_page` |
| GET | `calls/{id}` | Detail: ringkasan, segmen (`mine` = "Saya"), action items |
| GET | `calls/{id}/audio` | Audio dengan dukungan Range; 410 bila sudah lewat masa simpan |
| PATCH | `calls/{id}/speakers` | Tukar label Saya dan Lawan |
| POST | `calls/{id}/retry` | Proses ulang panggilan `failed`, atau `pending` yang sudah terunggah penuh tetapi tidak bergerak lebih dari 2 jam (job-nya hilang dari antrean); status lain 409 |
| DELETE | `calls/{id}` | Hapus permanen (204); 409 saat `processing` atau Drive menolak |
| GET | `calls/action-items` | Tugas yang belum selesai |
| PATCH | `calls/action-items/{id}` | Body `{ "done": true }` |

## Konfigurasi `.env`

| Variabel | Isi |
| --- | --- |
| `OWNER_USER_ID` | ID akun GovFac yang boleh membuka transkrip. Daftar dan login dulu, lalu ambil `id` dari `GET /api/v1/auth/me`. Kosong berarti tidak ada yang bisa. Menggantikan `OWNER_EMAIL`: registrasi terbuka, jadi siapa pun bisa mendaftar lebih dulu dengan email pemilik. |
| `GOOGLE_SERVICE_ACCOUNT_JSON` | Path berkas kredensial Google: konfigurasi tanpa kunci (server Azure) atau kunci service account. Di Docker sudah diisi `/run/secrets/google-service-account.json`. |
| `DRIVE_INBOX_FOLDER_ID` | ID folder `Call_Recordings_Inbox` (bagian terakhir URL folder) |
| `GEMINI_API_KEY`, `GEMINI_PAID_TIER` | Key dari project berbilling; `GEMINI_PAID_TIER=true` baru diisi setelah billing aktif |
| `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID` | Opsional, untuk notifikasi. Tautannya memakai `FRONTEND_URL`. |
| `CALL_AUDIO_RETENTION_DAYS`, `CALL_TRANSCRIPT_RETENTION_DAYS` | Masa simpan, bawaan 7 dan 90 hari |

Rahasia hanya disimpan di `.env` dan `secrets/`; keduanya tidak masuk git maupun image Docker.

### Google Cloud

1. Buat project di Google Cloud Console, lalu aktifkan **Google Drive API**.
2. **Service account**: buat satu, tanpa role apa pun di project. Cara server masuk sebagai akun ini ada dua:
   - **Tanpa kunci (dipakai di server Azure).** Lihat [Akses tanpa kunci](#akses-tanpa-kunci-di-server-azure).
   - **Dengan kunci (untuk di laptop).** Unduh kunci JSON-nya ke `backend/secrets/google-service-account.json`. Organisasi Google baru biasanya melarang cara ini.
3. Di Google Drive, buat folder `Call_Recordings_Inbox` dan bagikan **hanya folder itu** ke email service account sebagai Editor.

#### Akses tanpa kunci di server Azure

VM membuktikan dirinya ke Google memakai identitas Azure-nya (workload identity federation). Tidak ada rahasia yang disimpan, jadi tidak ada yang bisa bocor atau kedaluwarsa.

1. Azure: aktifkan managed identity di VM, lalu buat app registration tanpa secret dengan Application ID URI `api://<appId>`. App ini hanya menjadi alamat tujuan token.
2. Google Cloud: aktifkan **Google Drive API** dan **IAM Service Account Credentials API**.
3. Google Cloud, **Workload Identity Federation**: buat pool dan provider OIDC.
   - Issuer: `https://sts.windows.net/<tenantId>/` (dengan garis miring di akhir)
   - Allowed audience: `api://<appId>`
   - Mapping: `google.subject` = `assertion.sub`
   - Condition: `assertion.sub == '<principalId VM>'`, supaya hanya VM ini yang diterima
4. Di pool itu, pilih **Grant access** dengan service account impersonation untuk subject `<principalId VM>`.
5. Simpan konfigurasi ini di `backend/secrets/google-service-account.json`:

```json
{
  "type": "external_account",
  "audience": "//iam.googleapis.com/projects/<nomorProject>/locations/global/workloadIdentityPools/<pool>/providers/<provider>",
  "subject_token_type": "urn:ietf:params:oauth:token-type:jwt",
  "token_url": "https://sts.googleapis.com/v1/token",
  "service_account_impersonation_url": "https://iamcredentials.googleapis.com/v1/projects/-/serviceAccounts/<email service account>:generateAccessToken",
  "credential_source": {
    "url": "http://169.254.169.254/metadata/identity/oauth2/token?api-version=2018-02-01&resource=api%3A%2F%2F<appId>",
    "headers": { "Metadata": "true" },
    "format": { "type": "json", "subject_token_field_name": "access_token" }
  }
}
```

### Gemini

Buat API key di Google AI Studio untuk project yang **billing-nya aktif**. Free tier tidak dipakai karena data free tier boleh dipakai Google untuk melatih model. Selama `GEMINI_PAID_TIER` belum `true`, audio tidak pernah dikirim dan panggilan berstatus gagal dengan pesan yang jelas. Perkiraan biaya: Rp250 sampai Rp500 per panggilan 10 menit dengan model Flash.

### Telegram

Buat bot lewat `BotFather`, kirim satu pesan ke bot, lalu ambil `chat.id` dari `https://api.telegram.org/bot<TOKEN>/getUpdates`. Pesan hanya berisi "Rangkuman siap", nama kontak atau nomor, dan tautan ke halaman panggilan di frontend. Ringkasan dan transkrip tidak pernah dikirim karena Telegram tidak end-to-end encrypted.

## Setup ponsel Android (PBI-24)

iOS tidak didukung: tidak ada API perekaman panggilan seluler untuk aplikasi pihak ketiga.

1. Pasang **Cube ACR** dan **Cube ACR Helper**, lalu aktifkan Helper di Aksesibilitas agar suara lawan bicara ikut terekam.
2. Rekam otomatis semua panggilan masuk dan keluar. Format audio: **M4A**. Gemini tidak bisa membaca AMR atau 3GP.
3. Nama file harus memuat tanggal, jam, dan nomor, misalnya `2026-11-29_19-30_+6281xxx.m4a`. Format lain yang memuat tanggal-jam (`yyyy-MM-dd HH-mm` atau `yyyyMMddHHmmss`) dan nomor juga terbaca. Bila tidak terbaca, label memakai nama file.
4. Unggah otomatis ke folder Drive `Call_Recordings_Inbox`, lewat backup Google Drive di Cube ACR atau aplikasi sinkronisasi folder dengan mode unggah saja. File harus sampai paling lambat 5 menit setelah internet aktif.
5. Uji dengan satu panggilan: dalam beberapa menit panggilan itu muncul di dashboard. Bila ada peringatan "Hanya satu suara yang terekam", periksa lagi Helper. Ulangi uji ini setiap kali Android atau Cube ACR diperbarui.

Untuk telepon kerja atau klien, beri tahu lawan bicara bahwa panggilan direkam, atau minta persetujuannya, sebelum percakapan dimulai.

## Cara kerja

- **Deteksi (PBI-26)**: scheduler membaca `changes.list` dan menyimpan page token di tabel `call_sync_states`. Rekaman baru diproses hanya jika Drive memberi `md5Checksum` dan ukuran serta checksum-nya sama di dua poll berturut-turut, supaya file yang masih diunggah tidak terkirim setengah jadi. `drive_file_id` unik, jadi satu file tidak pernah menjadi dua baris.
- **Pemrosesan (PBI-27, PBI-28)**: audio diunggah lewat Gemini Files API, bukan inline yang dibatasi 20 MB. Satu request dengan `responseSchema` menghasilkan segmen pembicara A/B, ringkasan, action items, tag, tebakan pembicara "Saya", dan flag `one_sided`. JSON yang tidak sesuai schema dianggap gagal. Status panggilan: `pending`, `processing`, `done`, atau `failed`. Panggilan gagal bisa diproses ulang dari dashboard.
- **Dashboard (PBI-30 sampai PBI-33)**: feed berhalaman dengan filter tag dan status, pencarian kata di semua transkrip (ILIKE dengan indeks pg_trgm), transkrip bergaya chat yang bisa diklik untuk memutar audio dari detik itu, tombol tukar label Saya dan Lawan, serta checklist tugas. Audio dialirkan lewat endpoint yang butuh login, dengan dukungan seek. Tidak ada link publik Drive.
- **Retensi (PBI-34)**: umur dihitung dari waktu panggilan (dari nama file, atau saat file pertama terlihat bila nama file tidak memuatnya). Tiap hari audio yang lebih tua dari 7 hari dihapus dari Drive, salinan lokal, dan Gemini. Panggilan yang lebih tua dari 90 hari dihapus seluruhnya. Tombol "Hapus permanen" menghapus file Drive, file Gemini, salinan lokal, dan baris basis data setelah konfirmasi. Bila Gemini menolak penghapusan, kejadian itu hanya dicatat di log karena Gemini menghapus file unggahan sendiri setelah 48 jam.

## Batasan yang perlu diketahui

- **Hapus file di Drive.** Google Drive hanya mengizinkan pemilik file menghapusnya dari My Drive. Rekaman diunggah oleh akun Anda, sedangkan service account hanya Editor, sehingga Drive menolak penghapusan. Agar penghapusan otomatis berjalan, taruh `Call_Recordings_Inbox` di **shared drive** (Google Workspace) dan jadikan service account Content manager. Tanpa itu, tombol hapus berhenti dengan pesan dan tidak menghapus apa pun; job retensi tetap menghapus salinan lokal dan Gemini, mencatat peringatan di log, lalu mencoba Drive lagi keesokan harinya.
- **Sesi audio.** Pemutar audio memakai cookie sesi yang sama dengan API. Bila halaman dibiarkan terbuka lebih dari 15 menit, muat ulang halaman sebelum memutar.
