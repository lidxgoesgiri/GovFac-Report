# Catatan Landing Page

Halaman depan ada di `src/pages/Landing.jsx` (route `/`, hanya untuk pengunjung yang belum masuk).
Komponen Watermelon UI yang diadaptasi ada di `src/components/landing/watermelon.jsx`.

## Urutan cerita

1. Hero: judul dua warna dan mosaik foto fasilitas umum.
2. Masalahnya: empat masalah laporan warga.
3. Siapa kami: penjelasan singkat layanan.
4. Mengapa kami: tiap masalah dipasangkan dengan fitur yang menjawabnya.
5. Cara kerjanya: enam tahap status laporan (diambil dari `constants.js`).
6. Siapa melakukan apa: peran Masyarakat, Admin, Pemerintah.
7. Ajakan membuat akun, lalu footer.

## Belum dikerjakan

- [ ] **Data nyata untuk bagian Masalahnya.** Saat ini keempat masalah ditulis sebagai gambaran umum, tanpa angka. Bila ada data yang bisa dikutip (misalnya jumlah keluhan yang tidak tertangani, atau lama rata-rata penanganan), tambahkan beserta sumbernya. Jangan menampilkan angka tanpa sumber.
- [ ] **Foto dari lapangan.** Foto sekarang dari Unsplash (lisensi Unsplash, dimuat dari CDN Unsplash). Bila ada foto kerusakan dan perbaikan yang nyata, ganti ID di objek `PHOTOS` pada `Landing.jsx`.
- [ ] **Kontak dan media sosial di footer.** Sengaja dikosongkan karena belum ada data resmi. Tambahkan alamat, email, atau akun media sosial bila sudah tersedia.
- [x] **Nama aplikasi.** Diganti dari "Lapor Infrastruktur" menjadi **Benahi** (frontend: `Landing.jsx`, `Auth.jsx`, `index.html`, `package.json`). Nama di backend (email, `APP_NAME`) belum diubah dan menjadi urusan tim backend. Ketersediaan domain, nama di toko aplikasi, dan merek di DJKI belum dicek.
