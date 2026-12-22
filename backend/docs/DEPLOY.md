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

## Deploy backend

Jalankan dari folder `backend/`. Ganti `<commit>` dengan commit di `main`, misalnya hasil `git rev-parse origin/main`.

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

Foto laporan disimpan di volume Docker `storage_app` dan belum ikut dicadangkan.

## Image otomatis

Setiap merge ke `main` yang lolos CI dibangun menjadi image produksi oleh workflow `Image Backend`, lalu disimpan di `ghcr.io/lidxgoesgiri/govfac-report:<commit>`. Dengan begitu, image yang rusak ketahuan sebelum menyentuh server.

## Bila ada masalah

| Gejala | Yang dicek |
| --- | --- |
| API tidak menjawab | Server mungkin tidur: `az vm start -g rg-govfac-report-kr -n vm-govfac-backend`, tunggu sekitar 35 detik |
| Error 500 | Log aplikasi di server: `docker compose -f compose.prod.yaml logs --tail 100 app` |
| Laporan tertahan di Validasi AI | Log antrean: `docker compose -f compose.prod.yaml logs --tail 100 queue` |
| Rekaman hotline tidak diproses | `docker compose -f compose.prod.yaml logs --tail 100 scheduler calls-worker`, lalu lihat [CALL-TRANSCRIPT.md](CALL-TRANSCRIPT.md) |
| Email tidak terkirim | `MAIL_*` di `.env` server. Selama `MAIL_MAILER=log`, email hanya masuk log |
