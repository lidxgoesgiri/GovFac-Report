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
// Delapan status diringkas menjadi empat arti untuk warga (plus dibatalkan). Label tetap nama tahap,
// hanya warnanya yang mengikuti arti, jadi warga cukup mengingat: kuning dicek, biru disetujui,
// hijau dikerjakan, merah perlu perbaikan.
export const STATUS_GROUP = {
  ai_validation: 'checking', admin_review: 'checking',
  approved: 'approved', forwarded: 'approved', gov_approved: 'approved',
  scheduled: 'working', rejected: 'fix', cancelled: 'cancelled',
}
export const GROUP_INFO = {
  checking: { label: 'Sedang dicek', hint: 'Diperiksa AI atau Admin', dot: '#E09A12', badge: 'bg-sun-50 text-on-sun-50' },
  approved: { label: 'Disetujui', hint: 'Disetujui Admin atau Pemerintah', dot: '#2F6FC4', badge: 'bg-info-50 text-on-info-50' },
  working: { label: 'Dikerjakan', hint: 'Sudah ada jadwal perbaikan', dot: '#1B7A46', badge: 'bg-brand text-white' },
  fix: { label: 'Perlu perbaikan', hint: 'Bisa diedit lalu dikirim ulang', dot: '#C8372A', badge: 'bg-danger-50 text-on-danger-50' },
  cancelled: { label: 'Dibatalkan', hint: 'Dibatalkan oleh pelapor', dot: '#8A938E', badge: 'bg-quiet text-on-quiet' },
}
export const GROUPS = ['checking', 'approved', 'working', 'fix', 'cancelled']
export const STATUS_STYLE = Object.fromEntries(Object.entries(STATUS_GROUP).map(([s, g]) => [s, GROUP_INFO[g].badge]))
export const STATUS_HEX = Object.fromEntries(Object.entries(STATUS_GROUP).map(([s, g]) => [s, GROUP_INFO[g].dot]))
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
export const REPORT_LIMITS = { title: 100, description: 2000, photos: 5, photoBytes: 5 * 1024 * 1024, tags: 5, tagLength: 30 }

export const HOME = { user: '/user/community', admin: '/admin/dashboard', government: '/government/dashboard' }
export const ROLE_LABEL = { user: 'Masyarakat', admin: 'Admin', government: 'Pemerintah' }
