// Alamat API backend (lihat backend/README.md).
export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api/v1'

// Nilai status mengikuti enum backend (backend/app/Modules/Shared/Enums/ReportStatus.php).
// Yang tampil ke pengguna adalah STATUS_LABEL; kunci status jangan diubah tanpa menyamakan dengan backend.
export const STATUS_LABEL = {
  ai_validation: 'Validasi AI',
  admin_review: 'Ditinjau Admin',
  approved: 'Disetujui Admin',
  forwarded: 'Diteruskan',
  gov_approved: 'Disetujui Pemerintah',
  scheduled: 'Terjadwal',
  rejected: 'Ditolak',
  cancelled: 'Dibatalkan',
}
// Delapan status diringkas menjadi empat arti untuk warga (plus dibatalkan), dipakai untuk kartu jumlah
// dan saringan Laporan saya. Di aplikasi, status dibedakan lewat ikon dan nama tahapnya, bukan warna.
export const STATUS_GROUP = {
  ai_validation: 'checking', admin_review: 'checking',
  approved: 'approved', forwarded: 'approved', gov_approved: 'approved',
  scheduled: 'working', rejected: 'fix', cancelled: 'cancelled',
}
export const GROUP_INFO = {
  checking: { label: 'Sedang dicek', hint: 'Diperiksa AI atau Admin' },
  approved: { label: 'Disetujui', hint: 'Disetujui Admin atau Pemerintah' },
  working: { label: 'Dikerjakan', hint: 'Sudah ada jadwal perbaikan' },
  fix: { label: 'Perlu perbaikan', hint: 'Bisa diedit lalu dikirim ulang' },
  cancelled: { label: 'Dibatalkan', hint: 'Dibatalkan oleh pelapor' },
}
export const GROUPS = ['checking', 'approved', 'working', 'fix', 'cancelled']
// Jumlah laporan per arti status, dari by_status GET /me/report-stats.
export const countGroups = (by = {}) => Object.fromEntries(GROUPS.map(g => [g, Object.entries(STATUS_GROUP).filter(([, x]) => x === g).reduce((n, [s]) => n + (by[s] || 0), 0)]))
// Warna chip tahap khusus halaman depan (Landing), dibiarkan sama seperti sebelum redesign.
export const STATUS_STYLE = {
  ai_validation: 'bg-violet-50 text-violet-800 ring-1 ring-violet-200 dark:bg-[#2A1F45] dark:text-[#D4C4FF] dark:ring-[#46367A]',
  admin_review: 'bg-[#FEF3C7] text-[#B45309] ring-1 ring-[#FDE68A] dark:bg-[#3A2A0C] dark:text-[#FCD58A] dark:ring-[#6B4E16]',
  approved: 'bg-[#E0F2FE] text-[#0369A1] ring-1 ring-[#BAE6FD] dark:bg-[#0C2A3D] dark:text-[#9FD8FA] dark:ring-[#1D4A66]',
  forwarded: 'bg-[#EEF2FF] text-[#4F46E5] ring-1 ring-[#C7D2FE] dark:bg-[#1E2145] dark:text-[#C3C8FF] dark:ring-[#363C7A]',
  gov_approved: 'bg-[#ECFDF5] text-[#047857] ring-1 ring-[#A7F3D0] dark:bg-[#0D3324] dark:text-[#8EE6BD] dark:ring-[#1B5A3E]',
  scheduled: 'bg-brand text-white',
  rejected: 'bg-surface text-danger ring-1 ring-danger',
  cancelled: 'bg-slate-100 text-slate-600 ring-1 ring-slate-200 dark:bg-[#232B27] dark:text-[#AEB8B2] dark:ring-[#36413B]',
}
// Kalimat "Langkah berikutnya" di kartu laporan, dengan bahasa sehari-hari.
export const STEP_NEXT = {
  ai_validation: 'Bila lolos pemeriksaan AI, laporan masuk antrean Admin.',
  admin_review: 'Admin menyetujui laporan atau meminta pelapor melengkapinya.',
  approved: 'Admin meneruskan laporan ke Pemerintah.',
  forwarded: 'Pemerintah menyetujui dan menandatangani laporan.',
  gov_approved: 'Pemerintah menetapkan jadwal perbaikan.',
  scheduled: 'Petugas datang sesuai jadwal perbaikan.',
}
// Jenis kerusakan di formulir dan saringan Komunitas. Tetap dikirim ke backend sebagai tag biasa.
export const CATEGORIES = [
  { tag: 'jalan_rusak', label: 'Jalan' },
  { tag: 'trotoar', label: 'Trotoar' },
  { tag: 'penerangan_jalan', label: 'Lampu jalan' },
  { tag: 'drainase', label: 'Saluran air' },
  { tag: 'jembatan', label: 'Jembatan' },
  { tag: 'fasilitas_umum', label: 'Lainnya' },
]
export const CATEGORY_LABEL = Object.fromEntries(CATEGORIES.map(c => [c.tag, c.label]))
// Alur normal sesuai tabel transisi backend (ReportStatusTransitions). rejected dan cancelled keluar dari alur.
export const PIPELINE = ['ai_validation', 'admin_review', 'approved', 'forwarded', 'gov_approved', 'scheduled']
export const STEP_INFO = {
  ai_validation: 'Laporan diperiksa otomatis oleh AI',
  admin_review: 'Lolos validasi AI, menunggu ditinjau Admin',
  approved: 'Admin menyetujui laporan',
  forwarded: 'Admin meneruskan laporan ke Pemerintah',
  gov_approved: 'Pemerintah menyetujui dengan tanda tangan digital',
  scheduled: 'Pekerjaan perbaikan dijadwalkan',
}
export const REASON_LABEL = { duplicate: 'Duplikat', unclear_evidence: 'Bukti kurang jelas', not_public_facility: 'Bukan fasilitas umum', incomplete: 'Tidak lengkap', other: 'Lainnya' }
export const CRITICALITY_LABEL = { low: 'Rendah', medium: 'Sedang', high: 'Tinggi' }
// Titik warna urgensi untuk label netral (daftar laporan dan chip di atas foto).
export const CRITICALITY_DOT = { high: '#C8372A', medium: '#E09A12', low: '#8A938E' }
// Tingkat kritis diisi validasi AI di backend. Warna naik dari tenang ke mendesak.
export const CRITICALITY_STYLE = {
  high: 'bg-[#FDE8E8] text-[#9A1515] ring-1 ring-[#F5C2C2] dark:bg-[#3A1515] dark:text-[#FFB4B4] dark:ring-[#6B2424]',
  medium: 'bg-[#FEF3C7] text-[#92400E] ring-1 ring-[#FDE68A] dark:bg-[#3A2A0C] dark:text-[#FCD58A] dark:ring-[#6B4E16]',
  low: 'bg-[#EEF2EF] text-[#3F4A44] ring-1 ring-[#D5DCD8] dark:bg-[#1F2A24] dark:text-[#B9C7BF] dark:ring-[#33443A]',
}
// PBI-8: hanya laporan ditolak yang bisa diedit. PBI-9: batal selama pemerintah belum menyetujui.
export const EDITABLE = ['rejected']
export const CANCELLABLE = ['ai_validation', 'admin_review', 'approved', 'forwarded']
export const FEED_STATUSES = ['admin_review', 'approved', 'forwarded', 'gov_approved', 'scheduled']
export const GOV_STATUSES = ['forwarded', 'gov_approved', 'scheduled']

// Batas formulir laporan, sama dengan StoreReportRequest di backend.
export const REPORT_LIMITS = { title: 100, description: 2000, location: 255, photos: 5, photoBytes: 5 * 1024 * 1024, tags: 5, tagLength: 30 }

export const HOME = { user: '/user/community', admin: '/admin/dashboard', government: '/government/dashboard' }
export const ROLE_LABEL = { user: 'Masyarakat', admin: 'Admin', government: 'Pemerintah' }
