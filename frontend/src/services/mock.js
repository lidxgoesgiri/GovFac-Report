// Data dummy di memori. Dipakai untuk (a) mode demo penuh (VITE_USE_MOCK=true) dan
// (b) fitur yang endpoint backend-nya belum ada. Bentuk datanya sama dengan ./api.js,
// dan nilai status mengikuti enum backend (lihat constants.js).
import { FEED_STATUSES } from '../constants'

const wait = (v, ms = 400) => new Promise(r => setTimeout(() => r(structuredClone(v)), ms))
const fail = (m, status) => new Promise((_, j) => setTimeout(() => j(Object.assign(new Error(m), { status, fields: {} })), 300))
const today = (d = 0) => new Date(Date.now() + d * 864e5).toISOString().slice(0, 10)
const now = () => new Date().toISOString()
const h = (status, note, actor = null) => ({ status, from: null, note, reason: null, actor, at: now() })

// ---------- DUMMY DATA ----------
const users = [
  { id: 1, name: 'Budi Santoso', email: 'user@demo.com', password: 'password123', role: 'user' },
  { id: 2, name: 'Admin Kota', email: 'admin@demo.com', password: 'password123', role: 'admin' },
  { id: 3, name: 'Dinas PU', email: 'gov@demo.com', password: 'password123', role: 'government' },
]
const seed = (id, title, tag, location, status, userId, author, likes, x = {}) => ({
  id, code: `GFR-DEMO-${String(id).padStart(4, '0')}`, title, tags: [tag], location, latitude: x.latitude ?? -7.257472, longitude: x.longitude ?? 112.752088, status, userId, author, likes, likesCount: likes.length,
  description: `${title}. Kondisi sudah mengganggu pengguna jalan dan perlu segera ditangani oleh instansi terkait.`,
  criticality: null, photos: [], date: today(-id), schedule: null, signature: null, history: [h(status, 'Data contoh (dummy).')], ...x,
})
// Foto contoh dari Unsplash (lisensi Unsplash), sama dengan yang dipakai halaman depan.
const unsplash = (...ids) => ids.map((id, i) => ({ id: `demo-${id}-${i}`, url: `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&w=1080&q=70` }))
const reports = [
  seed(1, 'Jalan berlubang di Jl. Raya Darmo', 'jalan_rusak', 'Jl. Raya Darmo, Surabaya', 'admin_review', 1, 'Budi Santoso', [2], { criticality: 'high', photos: unsplash('1635068741358-ab1b9813623f', '1767326387947-76a57780e998') }),
  seed(2, 'Lampu jalan padam di Jl. Ngagel', 'penerangan_jalan', 'Jl. Ngagel, Surabaya', 'approved', 1, 'Budi Santoso', [], { criticality: 'medium', photos: unsplash('1776612649346-c72a8de37463') }),
  seed(3, 'Drainase tersumbat di Perum Wiyung', 'drainase', 'Wiyung, Surabaya', 'forwarded', 9, 'Siti Aminah', [1, 2, 3], { criticality: 'high', photos: unsplash('1560782205-4dd83ceb0270') }),
  seed(4, 'Trotoar retak di Taman Bungkul', 'fasilitas_umum', 'Taman Bungkul, Surabaya', 'gov_approved', 9, 'Siti Aminah', [1], { criticality: 'low', photos: unsplash('1768056088977-be5e941500e1', '1767326387947-76a57780e998') }),
  seed(5, 'Aspal amblas di Jl. Rungkut', 'jalan_rusak', 'Rungkut, Surabaya', 'scheduled', 1, 'Budi Santoso', [1, 3, 9], { criticality: 'high', photos: unsplash('1635068741358-ab1b9813623f', '1670962760739-c018027f745c', '1503708928676-1cb796a0891e'), schedule: { date: today(7), endDate: today(14), executor: 'Dinas PU Bina Marga', note: 'Penambalan dan pengaspalan ulang.', createdAt: new Date(Date.now() - 3 * 864e5).toISOString(), changes: [{ oldDate: today(4), oldEndDate: today(11), newDate: today(7), newEndDate: today(14), reason: 'Menunggu material aspal tiba.', actor: 'Dinas PU', at: now() }] } }),
]
const paginate = (list, page, perPage) => ({
  items: list.slice((page - 1) * perPage, page * perPage),
  meta: { page, lastPage: Math.max(1, Math.ceil(list.length / perPage)), total: list.length, perPage },
})

// ---------- AUTH ----------
// Sesi demo disimpan di localStorage agar bertahan saat halaman dimuat ulang.
const SESSION = 'mock-user'
export const me = () => {
  const u = JSON.parse(localStorage.getItem(SESSION) || 'null')
  return u ? wait(u, 100) : fail('Belum login.', 401)
}
export const login = (email, password) => {
  const u = users.find(x => x.email === email && x.password === password)
  if (!u) return fail('Email atau password salah.', 401)
  const { password: _, ...user } = u
  localStorage.setItem(SESSION, JSON.stringify(user))
  return wait({ user })
}
export const register = d => {
  if (users.some(x => x.email === d.email)) return fail('Email sudah terdaftar.', 422)
  users.push({ id: users.length + 10, name: d.name, email: d.email, password: d.password, role: 'user' })
  return login(d.email, d.password)
}
export const logout = () => { localStorage.removeItem(SESSION); return wait(null, 100) }
export const forgotPassword = () => wait({ ok: true })
export const resetPassword = () => wait({ ok: true })

// ---------- LAPORAN ----------
export const getReports = (f = {}) => wait(
  reports
    .filter(r => (!f.userId || r.userId === f.userId)
      && (!f.statuses || f.statuses.includes(r.status))
      && (!f.publicOnly || !['cancelled', 'rejected', 'ai_validation'].includes(r.status)))
    .sort((a, b) => b.id - a.id)
)
export const getMyReports = (user, { status, page = 1, perPage = 10 } = {}) =>
  wait(paginate(reports.filter(r => r.userId === user.id && (!status || r.status === status)).sort((a, b) => b.id - a.id), page, perPage))
export const getReport = (id, role) => {
  const r = reports.find(x => x.id === Number(id))
  if (!r) return fail('Laporan tidak ditemukan.', 404)
  // Hasil validasi AI hanya dikirim ke Admin, seperti GET /admin/reports/{id}.
  const passed = !['ai_validation', 'rejected'].includes(r.status) || r.history.some(x => x.status === 'admin_review')
  const aiValidation = role === 'admin' && r.status !== 'ai_validation'
    ? { verdict: passed ? 'pass' : 'fail', score: null, criticality: r.criticality, reasons: passed ? [] : ['Deskripsi terlalu singkat.'], model: 'rule-based (demo)', at: r.date }
    : null
  return wait({ ...r, aiValidation, likedByMe: r.likes.includes(actor()?.id) })
}
const stats = rs => {
  const by = {}
  rs.forEach(r => { by[r.status] = (by[r.status] || 0) + 1 })
  return wait({ total: rs.length, by })
}
export const getStats = () => stats(reports)
export const getMyStats = user => stats(reports.filter(r => r.userId === user.id))

// Validasi AI (demo): menyamakan aturan RuleBasedAiValidator di backend.
const HIGH_CRITICALITY_WORDS = ['bahaya', 'roboh', 'ambruk', 'runtuh', 'longsor', 'banjir', 'tumbang', 'korsleting', 'kecelakaan', 'korban']
const LOW_CRITICALITY_WORDS = ['kotor', 'coretan', 'vandal', 'pudar', 'kusam']
const detectCriticality = d => {
  const text = [d.title, d.description, ...(d.tags || [])].join(' ').toLowerCase()
  if (HIGH_CRITICALITY_WORDS.some(w => text.includes(w))) return 'high'
  if (LOW_CRITICALITY_WORDS.some(w => text.includes(w))) return 'low'
  return 'medium'
}
const validateAI = d => (d.description.trim().length < 20 ? 'Deskripsi terlalu singkat. Jelaskan kerusakan minimal 20 karakter.' : null)
const aiResult = d => {
  const reason = validateAI(d)
  return {
    status: reason ? 'rejected' : 'admin_review',
    criticality: detectCriticality(d),
    note: reason ? `Ditolak validasi AI: ${reason}` : 'Lolos validasi AI. Menunggu ditinjau Admin.',
  }
}
const toPhotos = files => files.map((f, i) => ({ id: `${Date.now()}-${i}`, url: URL.createObjectURL(f) }))

export const createReport = (d, user) => {
  const { status, criticality, note } = aiResult(d)
  const id = reports.length + 1
  const r = {
    id, code: `GFR-DEMO-${String(id).padStart(4, '0')}`, title: d.title.trim(), description: d.description.trim(), tags: d.tags, photos: toPhotos(d.photos),
    latitude: d.latitude ?? null, longitude: d.longitude ?? null, location: d.location?.trim() || null, criticality, userId: user.id, author: user.name, date: now(), likes: [], likesCount: 0, schedule: null, signature: null, history: [h(status, note)], status,
  }
  reports.push(r)
  return wait(r, 1200)
}
// Aturan sama dengan backend: edit hanya untuk laporan rejected (PBI-8), batal sebelum gov_approved (PBI-9).
export const updateMyReport = (id, d) => {
  const r = reports.find(x => x.id === Number(id))
  if (!r) return fail('Laporan tidak ditemukan.', 404)
  if (r.status !== 'rejected') return fail(`Laporan berstatus ${r.status} tidak bisa diedit.`, 409)
  const { status, criticality, note } = aiResult(d)
  Object.assign(r, { title: d.title.trim(), description: d.description.trim(), tags: d.tags, status, criticality })
  if (d.latitude != null && d.longitude != null) Object.assign(r, { latitude: d.latitude, longitude: d.longitude, location: d.location?.trim() || null })
  if (d.photos.length) r.photos = toPhotos(d.photos)
  r.history.push(h(status, `Laporan diedit. ${note}`))
  return wait(r, 1200)
}
export const cancelMyReport = (id, reason) => {
  const r = reports.find(x => x.id === Number(id))
  if (!r) return fail('Laporan tidak ditemukan.', 404)
  if (!['ai_validation', 'admin_review', 'approved', 'forwarded'].includes(r.status)) return fail(`Laporan berstatus ${r.status} tidak bisa dibatalkan.`, 409)
  return updateReport(id, { status: 'cancelled' }, reason ? `Dibatalkan pelapor: ${reason}` : 'Laporan dibatalkan oleh pelapor.').then(() => null)
}
const TAGS = ['jalan_rusak', 'drainase', 'penerangan_jalan', 'fasilitas_umum', 'trotoar', 'jembatan', 'taman']
export const suggestTags = q => wait(TAGS.filter(t => t.startsWith((q || '').toLowerCase())).slice(0, 8), 150)

// Dipakai untuk batal, verifikasi Admin, kirim ke Pemerintah, approval, dan penjadwalan.
export const updateReport = (id, patch, note, actor) => {
  const r = reports.find(x => x.id === Number(id))
  if (!r) return fail('Laporan tidak ditemukan.', 404)
  const { reason = null, ...rest } = patch
  Object.assign(r, rest)
  r.history.push({ ...h(r.status, note, actor?.name ?? null), reason })
  return wait(r, 300)
}

// ---------- KOMUNITAS ----------
export const toggleLike = (id, userId) => {
  const r = reports.find(x => x.id === Number(id))
  r.likes = r.likes.includes(userId) ? r.likes.filter(x => x !== userId) : [...r.likes, userId]
  r.likesCount = r.likes.length
  return wait(r, 150)
}

// Bentuk sama dengan GET /feed: laporan publik saja, bisa dicari, disaring status/tag/urgensi, dan diurutkan.
export const getFeed = ({ q, status, tag, criticality, sort = 'likes', page = 1, perPage = 20 } = {}, user) => {
  const term = (q || '').toLowerCase()
  const list = reports
    .filter(r => FEED_STATUSES.includes(r.status) && (!term || r.title.toLowerCase().includes(term)) && (!status || r.status === status) && (!tag || r.tags.includes(tag)) && (!criticality || r.criticality === criticality))
    .map(r => ({ ...r, likesCount: r.likes.length, likedByMe: !!user && r.likes.includes(user.id) }))
    .sort((a, b) => (sort === 'likes' ? b.likesCount - a.likesCount || b.id - a.id : b.id - a.id))
  return wait(paginate(list, page, perPage), 300)
}
export const setLike = (id, liked, user) => {
  const r = reports.find(x => x.id === Number(id))
  if (!r) return fail('Laporan tidak ditemukan.', 404)
  r.likes = liked ? [...new Set([...r.likes, user.id])] : r.likes.filter(x => x !== user.id)
  r.likesCount = r.likes.length
  return wait({ liked, likesCount: r.likesCount }, 150)
}

// ---------- AUDIT LOG (PBI-22): penetapan dan perubahan jadwal, sama dengan versi API ----------
// Tanggal saat jadwal pertama kali ditetapkan: nilai lama pada perubahan paling awal, atau tanggal sekarang bila belum pernah digeser.
const firstDates = s => { const c = [...(s.changes || [])].sort((a, b) => (a.at || '').localeCompare(b.at || ''))[0]; return c ? [c.oldDate, c.oldEndDate] : [s.date, s.endDate] }
export const getAudit = () => wait(reports.filter(r => r.schedule).flatMap(r => [
  ...(r.schedule.createdAt ? [{ id: `${r.id}-new`, iso: r.schedule.createdAt, actor: null, action: `Pekerjaan dijadwalkan ${firstDates(r.schedule).join(' s.d. ')} oleh ${r.schedule.executor}.`, reportId: r.id, title: r.title }] : []),
  ...(r.schedule.changes || []).map((c, i) => ({ id: `${r.id}-${i}`, iso: c.at, actor: c.actor, action: `Jadwal digeser dari ${c.oldDate} s.d. ${c.oldEndDate} ke ${c.newDate} s.d. ${c.newEndDate}. Alasan: ${c.reason}`, reportId: r.id, title: r.title })),
]).sort((x, y) => y.iso.localeCompare(x.iso)).map(({ iso, ...e }) => ({ ...e, at: new Date(iso).toLocaleString('id-ID'), actor: e.actor || 'Pemerintah' })), 300)

// Pencarian daftar Admin dan Pemerintah: judul, isi, atau kode laporan.
const matches = (r, q) => !q || [r.title, r.description, r.code].some(x => (x || '').toLowerCase().includes(q.toLowerCase()))

// ---------- RIWAYAT KEPUTUSAN ADMIN (PBI-16) ----------
export const getAdminHistory = ({ q, decision, from, to, page = 1, perPage = 10 } = {}) => wait(paginate(
  reports.flatMap(r => r.history.filter(x => ['approved', 'rejected'].includes(x.status)).map((x, i) => ({
    id: `${r.id}-${i}`, decision: x.status, reason: x.reason, note: x.note, actor: x.actor, at: x.at,
    report: { id: r.id, code: r.code, title: r.title, status: r.status, author: r.author },
  }))).filter(d => (!decision || d.decision === decision) && matches(d.report, q) && (!from || d.at.slice(0, 10) >= from) && (!to || d.at.slice(0, 10) <= to)).sort((a, b) => b.at.localeCompare(a.at)),
  page, perPage))

// ---------- VERIFIKASI ADMIN & PEMERINTAH ----------
// Bentuk dan aturan status sama dengan endpoint backend: aksi pada status yang salah ditolak 409.
const actor = () => JSON.parse(localStorage.getItem(SESSION) || 'null')
const decide = (id, from, patch, note) => {
  const r = reports.find(x => x.id === Number(id))
  if (!r) return fail('Laporan tidak ditemukan.', 404)
  if (r.status !== from) return fail(`Aksi ini hanya untuk laporan berstatus ${from}, bukan ${r.status}.`, 409)
  return updateReport(id, patch, note, actor()).then(() => null)
}
export const getAdminQueue = ({ q, page = 1, perPage = 20 } = {}) =>
  wait(paginate(reports.filter(r => r.status === 'admin_review' && matches(r, q)).map(r => ({ ...r, waitingSince: r.date })).sort((a, b) => a.id - b.id), page, perPage), 300)
export const getAdminStats = ({ from, to } = {}) => {
  const inRange = at => (!from || at.slice(0, 10) >= from) && (!to || at.slice(0, 10) <= to)
  const decisions = reports.flatMap(r => r.history).filter(x => x.actor && ['approved', 'rejected'].includes(x.status) && inRange(x.at))
  const byReason = { duplicate: 0, unclear_evidence: 0, not_public_facility: 0, incomplete: 0, other: 0 }
  decisions.filter(x => x.status === 'rejected').forEach(x => { byReason[x.reason || 'other'] += 1 })
  return wait({ submitted: reports.filter(r => inRange(r.date)).length, approved: decisions.filter(x => x.status === 'approved').length, rejected: decisions.filter(x => x.status === 'rejected').length, byReason }, 300)
}
export const approveReport = (id, note) => decide(id, 'admin_review', { status: 'approved' }, note || 'Laporan disetujui Admin.')
export const rejectReport = (id, reason, note) => decide(id, 'admin_review', { status: 'rejected', reason }, note)
export const forwardReport = id => decide(id, 'approved', { status: 'forwarded' }, 'Laporan diteruskan Admin ke Pemerintah.')

export const createStaffAccount = ({ name, email, role, position, agency }) => {
  if (users.some(u => u.email === email)) return Promise.reject(Object.assign(new Error('Email sudah terdaftar.'), { status: 422, fields: { email: 'Email sudah terdaftar.' } }))
  const account = { id: users.length + 10, name, email, role, position: position || null, agency: agency || null }
  users.push({ ...account, password: 'password123' })
  return wait(account)
}

const byStatus = status => reports.filter(r => r.status === status).sort((a, b) => b.id - a.id)
export const getGovReports = ({ status, page = 1, perPage = 20 } = {}) =>
  wait(paginate(reports.filter(r => (status ? r.status === status : ['forwarded', 'gov_approved', 'scheduled'].includes(r.status))).sort((a, b) => b.id - a.id), page, perPage), 300)
export const getGovQueue = ({ page = 1, perPage = 20 } = {}) => wait(paginate(byStatus('forwarded'), page, perPage), 300)
export const getGovSchedules = () => wait([...byStatus('gov_approved'), ...byStatus('scheduled')], 300)
export const getGovOverview = () => wait({
  by: { forwarded: byStatus('forwarded').length, gov_approved: byStatus('gov_approved').length, scheduled: byStatus('scheduled').length },
  queue: byStatus('forwarded').slice(0, 5),
  upcoming: byStatus('scheduled').filter(r => r.schedule).sort((a, b) => a.schedule.date.localeCompare(b.schedule.date)),
}, 300)
export const govApprove = (id, { signature, name, title }) =>
  decide(id, 'forwarded', { status: 'gov_approved', signature, signer: { name, title } }, `Laporan disahkan dengan tanda tangan digital oleh ${name} (${title}).`)
export const saveSchedule = (id, { date, endDate, executor, note, reason }, existing) => (existing
  ? decide(id, 'scheduled', { schedule: { ...existing, date, endDate, changes: [...(existing.changes || []), { oldDate: existing.date, oldEndDate: existing.endDate, newDate: date, newEndDate: endDate, reason, actor: actor()?.name ?? null, at: now() }] } }, `Jadwal digeser ke ${date} s.d. ${endDate}. Alasan: ${reason}`)
  : decide(id, 'gov_approved', { status: 'scheduled', schedule: { date, endDate, executor, note: note || null, createdAt: now(), changes: [] } }, `Pekerjaan dijadwalkan ${date} s.d. ${endDate} oleh ${executor}.`))

// ---------- NOTIFIKASI ----------
const notifications = [
  { id: 'demo-1', type: 'login', title: 'Login berhasil', message: 'Akun Anda baru saja masuk (mode demo).', readAt: null, at: now(), reportId: null, callId: null },
  { id: 'demo-2', type: 'report_rescheduled', title: 'Jadwal perbaikan berubah', message: 'Perbaikan untuk laporan GFR-DEMO-0005 digeser. Alasan: Menunggu material aspal tiba.', readAt: null, at: now(), reportId: 5, callId: null },
]
export const getNotifications = ({ page = 1, perPage = 10 } = {}) => wait(paginate(notifications, page, perPage), 200)
export const getUnreadCount = () => wait(notifications.filter(n => !n.readAt).length, 100)
export const markNotificationRead = id => { const n = notifications.find(x => x.id === id); if (n) n.readAt = now(); return wait(null, 100) }
export const markAllNotificationsRead = () => { notifications.forEach(n => { n.readAt ??= now() }); return wait(null, 100) }
