// Service layer: halaman hanya memanggil fungsi di sini.
//
// VITE_USE_MOCK=true  -> mode demo penuh, semua data dari ./mock.js (tanpa backend).
// VITE_USE_MOCK=false -> semua fitur memakai ./api.js (backend asli).
//
// Saat backend menambah endpoint: tulis fungsinya di api.js dan mock.js dengan bentuk data yang sama,
// lalu ekspor dari sini.
import * as api from './api'
import * as mock from './mock'

export const USE_MOCK = import.meta.env.VITE_USE_MOCK !== 'false'
const src = USE_MOCK ? mock : api

// ---------- Sudah tersambung ke backend (Sprint 1) ----------
// PBI-1 registrasi & login, PBI-2 lupa password
export const { me, login, register, logout, forgotPassword, resetPassword } = src
// PBI-5 formulir laporan, PBI-7 status laporan
export const { getMyReports, getMyStats, createReport, suggestTags } = src
// PBI-8 edit laporan rejected, PBI-9 pembatalan
export const { updateMyReport, cancelMyReport } = src
// PBI-3 notifikasi
export const { getNotifications, getUnreadCount, markNotificationRead, markAllNotificationsRead } = src
// PBI-16 riwayat keputusan Admin
export const { getAdminHistory } = src
// PBI-11, PBI-12 feed komunitas dan dukungan (like)
export const { getFeed, setLike } = src

// PBI-7 detail laporan untuk semua role (Pemerintah lewat GET /gov/reports/{id}), PBI-10 PDF resmi
export const { getReport } = src
export const downloadReportPdf = report => (USE_MOCK ? Promise.resolve(window.print()) : api.downloadReportPdf(report.id, report.code))
// PBI-15, PBI-16, PBI-17 verifikasi Admin dan meneruskan ke Pemerintah; statistik Admin
export const { getAdminQueue, getAdminStats, approveReport, rejectReport, forwardReport } = src
// SCRUM-110 pembuatan akun Admin dan Pemerintah oleh Admin
export const { createStaffAccount } = src
// PBI-18 s.d. PBI-22 Pemerintah: daftar, antrean, pengesahan bertanda tangan, penjadwalan
export const { getGovReports, getGovQueue, getGovSchedules, getGovOverview, govApprove, saveSchedule } = src
// PBI-22 audit log: penetapan dan perubahan jadwal
export const { getAudit } = src

// Hotline pengaduan Admin (PBI-28 s.d. PBI-38): selalu memakai API asli, khusus peran admin.
export const {
  getCalls,
  getCall,
  callAudioUrl,
  retryCall,
  swapCallSpeakers,
  deleteCall,
  createReportFromCall,
  getCallActionItems,
  setCallActionItemDone,
} = api


