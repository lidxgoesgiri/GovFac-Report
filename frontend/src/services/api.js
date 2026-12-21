// Implementasi API asli untuk endpoint yang sudah ada di backend (Sprint 1: PBI-1, 2, 3, 5, 7).
// Tiap fungsi mengembalikan bentuk data yang sama dengan versi mock di ./mock.js,
// sehingga halaman tidak perlu tahu sumber datanya.
import { clearXsrfToken, http } from './http'
import { disconnectRealtime } from './realtime'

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
  likedByMe: !!r.liked_by_me,
  userId: r.reporter?.id ?? null,
  author: r.reporter?.name ?? null,
  date: r.created_at,
  latitude: r.latitude ?? null,
  longitude: r.longitude ?? null,
  location: r.location ?? null,
  schedule: null,
  signature: null,
  history: history.map(toHistory),
})
// Jadwal backend {start_date, target_end_date, executor_name, note} -> bentuk halaman.
const toScheduleChange = c => ({ oldDate: c.old_start_date, oldEndDate: c.old_target_end_date, newDate: c.new_start_date, newEndDate: c.new_target_end_date, reason: c.reason, actor: c.changed_by?.name ?? null, at: c.created_at })
const toSchedule = s => (s ? { date: s.start_date, endDate: s.target_end_date, executor: s.executor_name, note: s.note ?? null, createdAt: s.created_at ?? null, changes: (s.changes ?? []).map(toScheduleChange) } : null)
const toAi = a => (a ? { verdict: a.verdict, score: a.score, criticality: a.criticality, reasons: a.reasons ?? [], model: a.model, at: a.validated_at } : null)
const toMeta = m => ({ page: m.current_page, lastPage: m.last_page, total: m.total, perPage: m.per_page })

// ---------- AUTH (PBI-1, PBI-2) ----------
// Pada same-origin, cookie XSRF-TOKEN bisa dibaca via document.cookie untuk menghemat panggilan
// /auth/me saat pengunjung belum login. Pada lintas domain (Vercel + Azure), cookie milik backend
// tidak terlihat di document.cookie sehingga /auth/me tetap dipanggil agar sesi & header XSRF pulih.
const hasSessionCookie = () => document.cookie.split('; ').some(c => c.startsWith('XSRF-TOKEN='))
const isCrossOriginApi = () => {
  try {
    return new URL(http.defaults.baseURL, window.location.origin).origin !== window.location.origin
  } catch {
    return false
  }
}
export const me = () => ((hasSessionCookie() || isCrossOriginApi())
  // Batas waktu pendek: saat VM backend tidur, layar "Menyalakan server" harus muncul cepat.
  ? http.get('/auth/me', { timeout: 10000 }).then(r => r.data.data)
  : Promise.reject(Object.assign(new Error('Belum login.'), { status: 401, fields: {} })))
export const login = (email, password) => http.post('/auth/login', { email, password }).then(r => ({ user: r.data.data.user }))
// Registrasi tidak memasang cookie sesi, jadi dilanjutkan dengan login.
export const register = async d => {
  await http.post('/auth/register', { name: d.name, email: d.email, password: d.password, password_confirmation: d.confirm })
  return login(d.email, d.password)
}
export const logout = () => http.post('/auth/logout').finally(() => { clearXsrfToken(); disconnectRealtime() }).then(() => null)
export const forgotPassword = email => http.post('/auth/forgot-password', { email }).then(r => r.data)
export const resetPassword = d => http.post('/auth/reset-password', { token: d.token, email: d.email, password: d.password, password_confirmation: d.confirm }).then(r => r.data)

// ---------- LAPORAN (PBI-5, PBI-7) ----------
export const getMyReports = (_user, { status, page = 1, perPage = 10 } = {}) =>
  http.get('/reports/mine', { params: { status: status || undefined, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(x => toReport(x)), meta: toMeta(r.data.meta) }))

// PBI-4: jumlah laporan per status dari GET /me/report-stats.
export const getMyStats = () => http.get('/me/report-stats').then(r => ({ total: r.data.data.total, by: r.data.data.by_status }))

// Detail laporan untuk semua role. Pemerintah memakai endpoint-nya sendiri karena hanya di sana ada
// tanda tangan digital; role lain mengambil jadwal dari GET /reports/{id}/schedule.
export const getReport = async (id, role = 'user') => {
  const history = http.get(`/reports/${id}/history`).then(r => r.data.data)
  if (role === 'government') {
    const [d, h] = await Promise.all([http.get(`/gov/reports/${id}`).then(r => r.data.data), history])
    const a = d.gov_approval
    return { ...toReport(d, h), schedule: toSchedule(d.schedule), signature: a?.signature_url ?? null, signer: a ? { name: a.signer_name, title: a.signer_title } : null }
  }
  // Admin membaca dari GET /admin/reports/{id} karena hanya di sana ada hasil validasi AI (PBI-15).
  const [d, h, s] = await Promise.all([
    http.get(role === 'admin' ? `/admin/reports/${id}` : `/reports/${id}`).then(r => r.data.data),
    history,
    http.get(`/reports/${id}/schedule`).then(r => r.data.data).catch(() => null),
  ])
  return { ...toReport(d, h), schedule: toSchedule(s), aiValidation: toAi(d.ai_validation) }
}

export const createReport = (d) => {
  const body = new FormData()
  body.append('title', d.title.trim())
  body.append('description', d.description.trim())
  if (d.latitude != null) body.append('latitude', String(d.latitude))
  if (d.longitude != null) body.append('longitude', String(d.longitude))
  if (d.location?.trim()) body.append('location', d.location.trim())
  d.photos.forEach(f => body.append('photos[]', f))
  d.tags.forEach(t => body.append('tags[]', t))
  return http.post('/reports', body).then(r => toReport(r.data.data))
}

// PBI-8: edit hanya untuk laporan rejected. Berkas tidak bisa dikirim lewat PUT multipart di PHP,
// jadi dikirim sebagai POST dengan _method=PUT (sama seperti tes backend). Foto lama dipertahankan bila tidak ada foto baru.
export const updateMyReport = (id, d) => {
  const body = new FormData()
  body.append('_method', 'PUT')
  body.append('title', d.title.trim())
  body.append('description', d.description.trim())
  if (d.latitude != null && d.longitude != null) {
    body.append('latitude', String(d.latitude))
    body.append('longitude', String(d.longitude))
    body.append('location', (d.location || '').trim())
  }
  d.tags.forEach(t => body.append('tags[]', t))
  d.photos.forEach(f => body.append('photos[]', f))
  return http.post(`/reports/${id}`, body).then(r => toReport(r.data.data))
}
// PBI-9: batal selama pemerintah belum menyetujui; alasan opsional.
export const cancelMyReport = (id, reason) => http.post(`/reports/${id}/cancel`, { reason: reason || null }).then(() => null)

export const suggestTags = q => http.get('/tags', { params: { q: q || undefined } }).then(r => r.data.data.map(t => t.name))

// ---------- KOMUNITAS (PBI-11, PBI-12) ----------
// Feed hanya berisi laporan yang sudah lolos validasi AI (lihat ReportFeed::VISIBLE_STATUSES di backend).
const toFeedItem = r => ({ ...toReport(r), schedule: toSchedule(r.schedule) })
export const getFeed = ({ q, status, tag, criticality, sort = 'likes', page = 1, perPage = 20 } = {}) =>
  http.get('/feed', { params: { q: q || undefined, status: status || undefined, tag: tag || undefined, criticality: criticality || undefined, sort, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(toFeedItem), meta: toMeta(r.data.meta) }))
// Dukungan bersifat idempoten di backend: PUT menambah, DELETE menghapus, keduanya mengembalikan jumlah terbaru.
export const setLike = (id, liked) => (liked ? http.put(`/reports/${id}/like`) : http.delete(`/reports/${id}/like`))
  .then(r => ({ liked: r.data.data.liked, likesCount: r.data.data.likes_count }))

// ---------- RIWAYAT KEPUTUSAN ADMIN (PBI-16) ----------
const toDecision = d => ({
  id: d.id, decision: d.decision, reason: d.reason_category, note: d.note, actor: d.decided_by?.name ?? null, at: d.decided_at,
  report: { id: d.report.id, code: d.report.code, title: d.report.title, status: d.report.status, author: d.report.reporter?.name ?? null },
})
export const getAdminHistory = ({ q, decision, from, to, page = 1, perPage = 10 } = {}) =>
  http.get('/admin/reports/history', { params: { q: q || undefined, decision: decision || undefined, from: from || undefined, to: to || undefined, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(toDecision), meta: toMeta(r.data.meta) }))

// ---------- VERIFIKASI ADMIN (PBI-15, PBI-16, PBI-17) ----------
export const getAdminQueue = ({ q, page = 1, perPage = 20 } = {}) =>
  http.get('/admin/reports/queue', { params: { q: q || undefined, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(x => ({ ...toReport(x), waitingSince: x.waiting_since })), meta: toMeta(r.data.meta) }))
export const getAdminStats = ({ from, to } = {}) => http.get('/admin/stats', { params: { from: from || undefined, to: to || undefined } }).then(r => {
  const d = r.data.data
  return { submitted: d.submitted, approved: d.approved, rejected: d.rejected, byReason: d.rejected_by_reason }
})
export const approveReport = (id, note) => http.post(`/admin/reports/${id}/approve`, { note: note || null }).then(() => null)
export const rejectReport = (id, reason, note) => http.post(`/admin/reports/${id}/reject`, { reason_category: reason, note }).then(() => null)
export const forwardReport = id => http.post(`/admin/reports/${id}/forward`).then(() => null)

// SCRUM-110: akun Admin atau Pemerintah. Pemiliknya menerima email berisi tautan untuk membuat password sendiri.
export const createStaffAccount = ({ name, email, role, position, agency }) =>
  http.post('/admin/users', { name, email, role, position: role === 'government' ? position : null, agency: role === 'government' ? agency : null }).then(r => r.data.data)

// ---------- PEMERINTAH (PBI-18 s.d. PBI-22) ----------
const toGovItem = x => ({ ...toReport(x), forwardedAt: x.forwarded_at ?? null })
export const getGovReports = ({ status, page = 1, perPage = 20 } = {}) =>
  http.get('/gov/reports', { params: { status: status || undefined, page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(toGovItem), meta: toMeta(r.data.meta) }))
export const getGovQueue = ({ page = 1, perPage = 20 } = {}) =>
  http.get('/gov/reports/queue', { params: { page, per_page: perPage } })
    .then(r => ({ items: r.data.data.map(toGovItem), meta: toMeta(r.data.meta) }))
const getSchedule = id => http.get(`/reports/${id}/schedule`).then(r => toSchedule(r.data.data))
// Daftar laporan pemerintah tidak memuat jadwal, jadi jadwal diambil per laporan (maks. satu halaman).
export const getGovSchedules = async () => {
  const [approved, scheduled] = await Promise.all([getGovReports({ status: 'gov_approved', perPage: 50 }), getGovReports({ status: 'scheduled', perPage: 50 })])
  const withSchedule = await Promise.all(scheduled.items.map(async r => ({ ...r, schedule: await getSchedule(r.id) })))
  return [...approved.items, ...withSchedule]
}
export const getGovOverview = async () => {
  const [queue, approved, all] = await Promise.all([getGovQueue({ perPage: 5 }), getGovReports({ status: 'gov_approved', perPage: 1 }), getGovSchedules()])
  const scheduled = all.filter(r => r.schedule)
  return {
    by: { forwarded: queue.meta.total, gov_approved: approved.meta.total, scheduled: scheduled.length },
    queue: queue.items,
    upcoming: scheduled.sort((a, b) => a.schedule.date.localeCompare(b.schedule.date)),
  }
}
// Tanggal saat jadwal pertama kali ditetapkan: nilai lama pada perubahan paling awal, atau tanggal sekarang bila belum pernah digeser.
const firstDates = s => { const c = [...(s.changes || [])].sort((a, b) => (a.at || '').localeCompare(b.at || ''))[0]; return c ? [c.oldDate, c.oldEndDate] : [s.date, s.endDate] }
// PBI-22: audit log adalah catatan jadwal (dibuat dan setiap perubahan tanggal). Tidak ada endpoint
// gabungan, jadi disusun dari jadwal tiap laporan terjadwal (maks. satu halaman, 50 laporan).
export const getAudit = async () => {
  const list = await getGovSchedules()
  return list.filter(r => r.schedule).flatMap(r => [
    ...(r.schedule.createdAt ? [{ id: `${r.id}-new`, iso: r.schedule.createdAt, actor: null, action: `Pekerjaan dijadwalkan ${firstDates(r.schedule).join(' s.d. ')} oleh ${r.schedule.executor}.`, reportId: r.id, title: r.title }] : []),
    ...r.schedule.changes.map((c, i) => ({ id: `${r.id}-${i}`, iso: c.at, actor: c.actor, action: `Jadwal digeser dari ${c.oldDate} s.d. ${c.oldEndDate} ke ${c.newDate} s.d. ${c.newEndDate}. Alasan: ${c.reason}`, reportId: r.id, title: r.title })),
  ]).sort((a, b) => (b.iso || '').localeCompare(a.iso || '')).map(({ iso, ...e }) => ({ ...e, at: iso ? new Date(iso).toLocaleString('id-ID') : '-', actor: e.actor || 'Pemerintah' }))
}
// Tanda tangan dari kanvas berupa data URL PNG; backend meminta berkas PNG.
export const govApprove = async (id, { signature, name, title }) => {
  const body = new FormData()
  body.append('signature', await (await fetch(signature)).blob(), 'tanda-tangan.png')
  body.append('signer_name', name)
  body.append('signer_title', title)
  return http.post(`/gov/reports/${id}/approve`, body).then(() => null)
}
// Jadwal baru: POST. Jadwal yang sudah ada hanya bisa digeser tanggalnya dengan alasan (PATCH), tidak dihapus.
export const saveSchedule = (id, { date, endDate, executor, note, reason }, existing) => (existing
  ? http.patch(`/gov/reports/${id}/schedule`, { start_date: date, target_end_date: endDate, reason })
  : http.post(`/gov/reports/${id}/schedule`, { start_date: date, target_end_date: endDate, executor_name: executor, note: note || null })
).then(() => null)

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
const toNotification = n => ({ id: n.id, type: n.type, title: n.data?.title ?? 'Notifikasi', message: n.data?.message ?? '', readAt: n.read_at, at: n.created_at, reportId: n.data?.report_id ?? null, callId: n.data?.call_id ?? null })
export const getNotifications = ({ page = 1, perPage = 10 } = {}) =>
  http.get('/notifications', { params: { page, per_page: perPage } }).then(r => ({ items: r.data.data.map(toNotification), meta: toMeta(r.data.meta) }))
export const getUnreadCount = () => http.get('/notifications/unread-count').then(r => r.data.data.count)
export const markNotificationRead = id => http.patch(`/notifications/${id}/read`).then(() => null)
export const markAllNotificationsRead = () => http.patch('/notifications/read-all').then(() => null)

// ---------- HOTLINE PENGADUAN ADMIN (PBI-28 s.d. PBI-38, khusus role:admin) ----------
const toCall = c => ({
  id: c.id,
  label: c.label,
  suggestedTitle: c.suggested_title ?? null,
  phoneNumber: c.phone_number ?? null,
  maskedPhoneNumber: c.masked_phone_number ?? c.phone_number ?? null,
  calledAt: c.called_at ?? null,
  durationSeconds: c.duration_seconds ?? null,
  status: c.status,
  category: c.category ?? null,
  suggestedTags: c.suggested_tags ?? [],
  reportId: c.report_id ?? null,
  convertedBy: c.converted_by ?? null,
  report: c.report ? {
    id: c.report.id,
    code: c.report.code ?? null,
    title: c.report.title,
    status: c.report.status,
  } : null,
  converter: c.converter ? {
    id: c.converter.id,
    name: c.converter.name,
  } : null,
  excerpt: c.excerpt ?? null,
  match: c.match ?? null,
  summary: c.summary ?? null,
  error: c.error ?? null,
  oneSided: !!c.one_sided,
  speakerConfidence: c.speaker_confidence ?? null,
  speakersSwapped: !!c.speakers_swapped,
  audioAvailable: !!c.audio_available,
  audioDeleted: !!c.audio_deleted,
  segments: (c.segments ?? []).map(s => ({
    id: s.id,
    speaker: s.speaker,
    startMs: s.start_ms,
    endMs: s.end_ms,
    text: s.text,
  })),
  actionItems: (c.action_items ?? []).map(i => ({ id: i.id, description: i.description, done: i.done, doneAt: i.done_at ?? null, doneBy: i.done_by?.name ?? null })),
})
const toCallActionItem = i => ({
  id: i.id,
  description: i.description,
  done: i.done,
  doneAt: i.done_at ?? null,
  doneBy: i.done_by?.name ?? null,
  call: i.call ? { id: i.call.id, label: i.call.label, calledAt: i.call.called_at } : null,
})

export const getCalls = ({ q, category, tag, status, from, to, page = 1, perPage = 20 } = {}) =>
  http.get('/admin/calls', {
    params: {
      q: q || undefined,
      category: category || undefined,
      tag: tag || undefined,
      status: status || undefined,
      from: from || undefined,
      to: to || undefined,
      page,
      per_page: perPage,
    },
  }).then(r => ({ items: r.data.data.map(toCall), meta: toMeta(r.data.meta) }))
export const getCall = id => http.get(`/admin/calls/${id}`).then(r => toCall(r.data.data))
// Audio dialirkan dengan cookie sesi yang sama, jadi bisa dipakai langsung sebagai src <audio>.
export const callAudioUrl = id => `${http.defaults.baseURL}/admin/calls/${id}/audio`
export const retryCall = id => http.post(`/admin/calls/${id}/retry`).then(r => toCall(r.data.data))
export const swapCallSpeakers = id => http.patch(`/admin/calls/${id}/speakers`).then(r => toCall(r.data.data))
export const deleteCall = id => http.delete(`/admin/calls/${id}`).then(() => null)
export const createReportFromCall = (id, { title, description, tags, latitude, longitude, location } = {}) =>
  http.post(`/admin/calls/${id}/report`, {
    title: title?.trim() || null,
    description: description?.trim() || null,
    tags: Array.isArray(tags) ? tags : [],
    latitude: latitude ?? null,
    longitude: longitude ?? null,
    location: location?.trim() || null,
  }).then(r => {
    const d = r.data.data
    return {
      ...toReport(d),
      callId: d.call_id ?? Number(id),
      convertedBy: d.converted_by ?? null,
    }
  })
export const getCallActionItems = () => http.get('/admin/calls/action-items').then(r => r.data.data.map(toCallActionItem))
export const setCallActionItemDone = (id, done) => http.patch(`/admin/calls/action-items/${id}`, { done }).then(r => toCallActionItem(r.data.data))
