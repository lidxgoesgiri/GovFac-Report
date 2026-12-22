# Deploy dan Rollback

Panduan merilis dan memulihkan aplikasi di produksi. Semua perintah dijalankan di laptop, bukan di server.

| Bagian | Tempat | Alamat |
| --- | --- | --- |
| Frontend | Vercel, project `govfac-report` | https://govfac-report.vercel.app |
| Backend | VM Azure `vm-govfac-backend`, resource group `rg-govfac-report-kr` | https://govfac-report-api.koreacentral.cloudapp.azure.com |

Server backend tidur setelah 30 menit tanpa pengunjung dan bangun sendiri saat situs dibuka. Jadi bila API tidak menjawab, cek dulu apakah server sedang tidur.

## Sebelum mulai

- Azure CLI sudah login: `az login`. Akun Anda harus punya akses ke resource group di atas.
- Vercel CLI sudah login: `vercel login`.
- Perubahan sudah di-merge ke `main` dan CI-nya hijau.

## Deploy otomatis backend

Setelah dipasang sekali (lihat di bawah), server mengecek `main` setiap 5 menit selama menyala. Commit baru dipasang sendiri bila CI-nya lolos. Bila server sedang tidur saat merge, versi baru dipasang sekitar 3 menit setelah server bangun.

- Yang dipasang adalah image dari workflow `Image Backend`, jadi sama persis dengan yang dibangun setelah CI lolos. Bila image-nya belum ada, server menunggu.
- Commit yang gagal dipasang tidak dicoba lagi. Server kembali ke versi lama dan menunggu commit berikutnya.
- Setelah rollback manual, versi yang ditinggalkan tidak dipasang lagi. Server menunggu commit berikutnya.
- Rollback ke versi sebelum 22 Desember 2026 ikut menghapus skrip ini dari server. Deploy otomatis jalan lagi setelah versi yang lebih baru dipasang manual.
- GitHub tidak punya akses ke Azure. Server yang bertanya ke GitHub, jadi tidak ada kunci yang disimpan.

Memasangnya, sekali saja, di server:

```bash
cd /home/azureuser/GovFac-Report/backend/docker/azure
sudo cp govfac-auto-deploy.service govfac-auto-deploy.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now govfac-auto-deploy.timer
```

Melihat hasilnya: `journalctl -u govfac-auto-deploy --since today`. Mematikannya: `sudo systemctl disable --now govfac-auto-deploy.timer`.

## Deploy backend manual

Dipakai untuk rollback atau bila deploy otomatis dimatikan. Jalankan dari folder `backend/`. Ganti `<commit>` dengan commit di `main`, misalnya hasil `git rev-parse origin/main`.

```bash
az vm start -g rg-govfac-report-kr -n vm-govfac-backend
az vm run-command invoke -g rg-govfac-report-kr -n vm-govfac-backend --command-id RunShellScript --scripts @docker/azure/deploy.sh --parameters <commit> build --query "value[0].message" -o tsv
```

Di PowerShell, tulis `"@docker/azure/deploy.sh"` dengan tanda kutip.

Skripnya mengerjakan ini berurutan:

1. Mencadangkan basis data ke `backend/backups/pre-deploy-*.dump`.
2. Mengambil kode dan membangun image versi itu.
3. Menjalankan migrasi, lalu mengganti kontainer.
4. Mengecek `/up`. Bila tidak menjawab, versi sebelumnya dipasang lagi.

**Berhasil bila baris terakhirnya `DEPLOY_OK <commit>`.** Azure selalu menjawab "succeeded" walau skripnya gagal, jadi baris itulah yang dilihat.

## Deploy frontend

Jalankan dari folder `frontend/`, setelah backend selesai:

```bash
vercel deploy --prod
```

## Rollback

**Backend.** Jalankan perintah deploy yang sama dengan commit lama. Migrasi tidak ikut dibatalkan. Itu aman selama migrasinya hanya menambah tabel atau kolom.

**Frontend.** Pilih deployment lama di dashboard Vercel lalu **Promote to Production**, atau jalankan `vercel rollback`.

## Rahasia di Azure Key Vault

Rahasia produksi (`APP_KEY`, `JWT_SECRET`, `DB_PASSWORD`, API key, dan sejenisnya) disimpan di Key Vault. Setiap deploy, `docker/azure/secrets.py` menyalinnya ke `.env` di server. Pengaturan yang bukan rahasia tetap diubah langsung di `.env`.

Server masuk ke Key Vault dengan identitasnya sendiri, jadi tidak ada kunci tambahan. Bila `KEY_VAULT_NAME` di `.env` kosong, bagian ini dilewati.

**Mengganti rahasia:** buka Key Vault di Azure Portal, pilih rahasianya, buat **New version**, lalu deploy ulang. Nama di Key Vault memakai tanda hubung: `GEMINI_API_KEY` menjadi `GEMINI-API-KEY`.

Yang perlu hati-hati:

- `DB_PASSWORD`: ganti dulu password-nya di PostgreSQL (`ALTER USER`), baru di Key Vault. Kalau terbalik, aplikasi tidak bisa membuka basis data.
- `APP_KEY` dan `JWT_SECRET`: menggantinya membuat semua pengguna harus login ulang, dan data yang dienkripsi dengan `APP_KEY` lama tidak bisa dibuka.

**Memindahkan rahasia pertama kali**, sekali saja: isi `KEY_VAULT_NAME` di `.env` server, beri identitas VM peran *Key Vault Secrets Officer*, lalu jalankan `sudo python3 docker/azure/secrets.py push`. Setelah itu turunkan perannya menjadi *Key Vault Secrets User*, yang hanya bisa membaca.

## Staging dan UAT

Staging adalah salinan aplikasi untuk uji penerimaan (UAT) sebelum rilis. Letaknya di VM yang sama supaya tidak ada biaya tambahan, tetapi basis data, foto, dan akunnya terpisah dari produksi. Tampilan dan API-nya di satu alamat: `https://<API_DOMAIN>:8443`.

```bash
az vm start -g rg-govfac-report-kr -n vm-govfac-backend
az vm run-command invoke -g rg-govfac-report-kr -n vm-govfac-backend --command-id RunShellScript --scripts @docker/azure/staging.sh --parameters up <branch> --query "value[0].message" -o tsv
```

| Perintah | Hasil |
| --- | --- |
| `up <branch>` | Memasang branch itu, lengkap dengan tampilannya. Tanpa nama branch, yang dipasang `main` |
| `test` | Menjalankan alur warga, admin, dan pemerintah secara otomatis, lalu menulis LOLOS atau GAGAL di tiap langkah |
| `down` | Mematikan staging. Datanya tetap ada |

**Berhasil bila baris terakhirnya `STAGING_OK`.** Staging mati sendiri saat server tidur, dan tidak menyala lagi sampai perintah `up` dijalankan.

- Port 8443 harus dibuka di Azure, sekali saja: `az network nsg rule create -g rg-govfac-report-kr --nsg-name vm-govfac-backendNSG -n staging-8443 --priority 1100 --access Allow --protocol Tcp --destination-port-ranges 8443`
- Akun ujinya `warga@benahi.local`, `admin@benahi.local`, dan `pemerintah@benahi.local`. Password-nya dibuat acak di `SEED_DEFAULT_PASSWORD`, berkas `/home/azureuser/GovFac-Staging/backend/.env` di server. Jangan ditulis di repo atau dokumen.
- Di staging, AI memakai aturan sederhana dan email hanya masuk log, jadi tidak ada biaya dan tidak ada email yang terkirim ke orang sungguhan. Hotline tidak dijalankan.

## Memulihkan basis data

Hanya bila data rusak, karena semua data setelah cadangan itu akan hilang. Cadangan ada di folder `backend/backups` di server:

- `govfac-*.dump`: cadangan harian, disimpan 7 hari
- `pre-deploy-*.dump`: dibuat setiap deploy, disimpan 30 hari

Masuk ke server, lalu dari folder `backend/`:

```bash
docker compose -f compose.prod.yaml stop app queue calls-worker scheduler
docker compose -f compose.prod.yaml exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists' < backups/<berkas>.dump
docker compose -f compose.prod.yaml up -d
```

## Foto laporan di Azure Blob Storage

Foto laporan, tanda tangan, dan PDF persetujuan disimpan di storage account `stgovfacreport`, container `laporan`. Isinya privat: aplikasi memberi tautan yang hanya membuka satu foto selama 15 menit. Server masuk dengan identitasnya sendiri, dan kunci akses storage-nya dimatikan.

Pengaturannya di `.env` server:

```
FILESYSTEM_DISK=azure
AZURE_STORAGE_ACCOUNT=stgovfacreport
AZURE_STORAGE_CONTAINER=laporan
```

- **Foto terhapus** bisa dikembalikan sampai 30 hari: di Azure Portal buka container `laporan`, aktifkan **Show deleted blobs**, lalu **Undelete**.
- **Rollback ke versi sebelum fitur ini** harus disertai `FILESYSTEM_DISK=local`, karena versi lama belum mengenal penyimpanan Azure. Foto yang diunggah setelah pindah tidak tampil selama itu.
- Rekaman hotline tetap di disk server, dan terhapus sendiri sesuai masa simpannya.

## Email

Email reset password dan undangan akun dikirim lewat Azure Communication Services `acs-govfac`, dari alamat gratis `DoNotReply@....azurecomm.net`. Tidak ada password SMTP.

```
MAIL_MAILER=azure
MAIL_FROM_ADDRESS=DoNotReply@<domain di email-govfac>
AZURE_COMMUNICATION_ENDPOINT=https://acs-govfac.asiapacific.communication.azure.com
```

Alamat gratis ini dibatasi Azure **5 email per menit dan 10 per jam**, dan lebih mudah masuk folder spam. Untuk pemakaian sungguhan, sambungkan domain sendiri di `email-govfac`.

## Image otomatis

Setiap merge ke `main` yang lolos CI dibangun menjadi image produksi oleh workflow `Image Backend`, lalu disimpan di `ghcr.io/lidxgoesgiri/govfac-report:<commit>`. Dengan begitu, image yang rusak ketahuan sebelum menyentuh server.

## Bila ada masalah

| Gejala | Yang dicek |
| --- | --- |
| API tidak menjawab | Server mungkin tidur: `az vm start -g rg-govfac-report-kr -n vm-govfac-backend`, tunggu sekitar 35 detik |
| Error 500 | Log aplikasi di server: `docker compose -f compose.prod.yaml logs --tail 100 app` |
| Laporan tertahan di Validasi AI | Log antrean: `docker compose -f compose.prod.yaml logs --tail 100 queue` |
| Rekaman hotline tidak diproses | `docker compose -f compose.prod.yaml logs --tail 100 scheduler calls-worker`, lalu lihat [CALL-TRANSCRIPT.md](CALL-TRANSCRIPT.md) |
| Email tidak terkirim | Cek folder spam, lalu log antrean: `docker compose -f compose.prod.yaml logs --tail 100 queue`. `TooManyRequests` berarti batas 10 email per jam tercapai |
| Foto tidak tampil | `docker compose -f compose.prod.yaml logs --tail 100 app`, cari `blob.core.windows.net` |
