// Implementasi API asli untuk endpoint yang sudah ada di backend (Sprint 1: PBI-1, 2, 3, 5, 7).
// Tiap fungsi mengembalikan bentuk data yang sama dengan versi mock di ./mock.js,
// sehingga halaman tidak perlu tahu sumber datanya.
import { http } from './http'

// ---------- Adapter: bentuk respons backend -> bentuk yang dipakai halaman ----------
const toHistory = h => ({ status: h.to_status, from: h.from_status, note: h.note, reason: h.reason_category, actor: h.actor?.name ?? null, at: h.created_at })
const toReport = (r, history = []) => ({
  id: r.id,
  code: r.code,
  title: r.title,
  description: r.description,
  status: r.status,
  criticality: r.criticality ?? null,
  tags: r.tags ?? [],
  photos: r.photos ?? [],
  likesCount: r.likes_count ?? 0,
  userId: r.reporter?.id ?? null,
  author: r.reporter?.name ?? null,
  date: r.created_at,
  location: null,
  schedule: null,
  signature: null,
  history: history.map(toHistory),
})
const toMeta = m => ({ page: m.current_page, lastPage: m.last_page, total: m.total, perPage: m.per_page })

// ---------- AUTH (PBI-1, PBI-2) ----------
// Cookie XSRF-TOKEN dipasang bersama cookie sesi dan bisa dibaca JavaScript. Bila tidak ada,
// pengunjung pasti belum login, jadi tidak perlu bertanya ke server (menghemat /auth/me dan /auth/refresh).
const hasSessionCookie = () => document.cookie.split('; ').some(c => c.startsWith('XSRF-TOKEN='))
export const me = () => (hasSessionCookie()
  ? http.get('/auth/me').then(r => r.data.data)
  : Promise.reject(Object.assign(new Error('Belum login.'), { status: 401, fields: {} })))
export const login = (email, password) => http.post('/auth/login', { email, password }).then(r => ({ user: r.data.data.user }))
// Registrasi tidak memasang cookie sesi, jadi dilanjutkan dengan login.
export const register = async d => {
  await http.post('/auth/register', { name: d.name, email: d.email, password: d.password, password_confirmation: d.confirm })
  return login(d.email, d.password)
}
export const logout = () => http.post('/auth/logout').then(() => null)
export const forgotPassword = email => http.post('/auth/forgot-password', { email }).then(r => r.data)
export const resetPassword = d => http.post('/auth/reset-password', { token: d.token, email: d.email, password: d.password, password_confirmation: d.confirm }).then(r => r.data)

// ---------- LAPORAN (PBI-5, PBI-7) ----------
export const getMyReports = (_user, { status, page = 1, perPage = 10 } = {}) =>
  http.get('/reports/mine', { params: { status: status || undefined, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(x => toReport(x)), meta: toMeta(r.data.meta) }))

// Belum ada endpoint statistik: hitung dari halaman pertama (maks. 50 laporan terbaru).
export const getMyStats = async user => {
  const { items, meta } = await getMyReports(user, { perPage: 50 })
  const by = {}
  items.forEach(r => { by[r.status] = (by[r.status] || 0) + 1 })
  return { total: meta.total, by }
}

export const getReport = async id => {
  const [detail, history] = await Promise.all([http.get(`/reports/${id}`), http.get(`/reports/${id}/history`)])
  return toReport(detail.data.data, history.data.data)
}

export const createReport = (d) => {
  const body = new FormData()
  body.append('title', d.title.trim())
  body.append('description', d.description.trim())
  d.photos.forEach(f => body.append('photos[]', f))
  d.tags.forEach(t => body.append('tags[]', t))
  return http.post('/reports', body).then(r => toReport(r.data.data))
}

export const suggestTags = q => http.get('/tags', { params: { q: q || undefined } }).then(r => r.data.data.map(t => t.name))

// ---------- RIWAYAT KEPUTUSAN ADMIN (PBI-16) ----------
const toDecision = d => ({
  id: d.id, decision: d.decision, reason: d.reason_category, note: d.note, actor: d.decided_by?.name ?? null, at: d.decided_at,
  report: { id: d.report.id, code: d.report.code, title: d.report.title, status: d.report.status, author: d.report.reporter?.name ?? null },
})
export const getAdminHistory = ({ decision, page = 1, perPage = 10 } = {}) =>
  http.get('/admin/reports/history', { params: { decision: decision || undefined, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(toDecision), meta: toMeta(r.data.meta) }))

// ---------- PDF RESMI (PBI-10) ----------
// Berkas dari GET /reports/{id}/pdf diunduh lewat axios agar cookie sesi dan penanganan 401 tetap berlaku.
export const downloadReportPdf = async (id, code) => {
  const r = await http.get(`/reports/${id}/pdf`, { responseType: 'blob', headers: { Accept: 'application/pdf' } })
  const url = URL.createObjectURL(r.data)
  const a = Object.assign(document.createElement('a'), { href: url, download: `${code || `laporan-${id}`}.pdf` })
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

// ---------- NOTIFIKASI (PBI-3) ----------
const toNotification = n => ({ id: n.id, type: n.type, title: n.data?.title ?? 'Notifikasi', message: n.data?.message ?? '', readAt: n.read_at, at: n.created_at })
export const getNotifications = ({ page = 1, perPage = 10 } = {}) =>
  http.get('/notifications', { params: { page, per_page: perPage } }).then(r => ({ items: r.data.data.map(toNotification), meta: toMeta(r.data.meta) }))
export const getUnreadCount = () => http.get('/notifications/unread-count').then(r => r.data.data.count)
export const markNotificationRead = id => http.patch(`/notifications/${id}/read`).then(() => null)
export const markAllNotificationsRead = () => http.patch('/notifications/read-all').then(() => null)

// ---------- TRANSKRIP PANGGILAN (Sprint 6, hanya pemilik / OWNER_EMAIL) ----------
const toCall = c => ({
  id: c.id,
  label: c.label,
  phoneNumber: c.phone_number,
  calledAt: c.called_at,
  durationSeconds: c.duration_seconds,
  status: c.status,
  tags: c.tags ?? [],
  excerpt: c.excerpt ?? null,
  match: c.match ?? null,
  summary: c.summary ?? null,
  error: c.error ?? null,
  oneSided: !!c.one_sided,
  audioAvailable: !!c.audio_available,
  audioDeleted: !!c.audio_deleted,
  segments: (c.segments ?? []).map(s => ({ id: s.id, mine: s.mine, startMs: s.start_ms, endMs: s.end_ms, text: s.text })),
  actionItems: c.action_items ?? [],
})
const toCallActionItem = i => ({ id: i.id, description: i.description, done: i.done, call: i.call ? { id: i.call.id, label: i.call.label, calledAt: i.call.called_at } : null })

export const getCallAccess = () => http.get('/calls/access').then(r => r.data.data.owner)
export const getCalls = ({ q, tag, status, page = 1, perPage = 20 } = {}) =>
  http.get('/calls', { params: { q: q || undefined, tag: tag || undefined, status: status || undefined, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(toCall), meta: toMeta(r.data.meta) }))
export const getCall = id => http.get(`/calls/${id}`).then(r => toCall(r.data.data))
// Audio dialirkan dengan cookie sesi yang sama, jadi bisa dipakai langsung sebagai src <audio>.
export const callAudioUrl = id => `${http.defaults.baseURL}/calls/${id}/audio`
export const retryCall = id => http.post(`/calls/${id}/retry`).then(r => toCall(r.data.data))
export const swapCallSpeakers = id => http.patch(`/calls/${id}/speakers`).then(r => toCall(r.data.data))
export const deleteCall = id => http.delete(`/calls/${id}`).then(() => null)
export const getCallActionItems = () => http.get('/calls/action-items').then(r => r.data.data.map(toCallActionItem))
export const setCallActionItemDone = (id, done) => http.patch(`/calls/action-items/${id}`, { done }).then(r => toCallActionItem(r.data.data))
