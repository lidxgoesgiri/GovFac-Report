import { useState } from 'react'
import { Link } from 'react-router-dom'
import { FileText, MailCheck, ShieldCheck, UserPlus, XCircle, Inbox } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, useDebounced, Async, ArrowLink, Button, Card, DateRange, Empty, Field, Filters, PageHeader, Pager, ReportList, StatCard, TagColumns, cx, fmtDate, validRange } from '../components/ui'
import { createStaffAccount, getAdminHistory, getAdminQueue, getAdminStats } from '../services'
import { REASON_LABEL, ROLE_LABEL } from '../constants'

// Statistik dari GET /admin/stats (bisa dibatasi rentang tanggal, PBI-13), antrean dari GET /admin/reports/queue.
// Rentang hanya memengaruhi statistik keputusan; jumlah antrean selalu yang menunggu saat ini.
export function AdminDashboard() {
  const [range, setRange] = useState({ from: '', to: '' })
  const s = useAsync(() => Promise.all([getAdminStats(validRange(range) ? range : {}), getAdminQueue({ perPage: 5 })]), [range.from, range.to])
  return (
    <>
      <PageHeader title="Ringkasan verifikasi" sub="Pantau antrean laporan yang lolos validasi AI dan keputusan Admin."
        action={<Link to="/admin/reports"><Button><Inbox size={16} />Buka antrean</Button></Link>} />
      <div className="mb-4">
        <DateRange value={range} onChange={setRange} />
        {validRange(range) && <p className="mt-2 text-xs text-muted">{range.from || range.to ? 'Statistik keputusan dibatasi rentang ini. Jumlah antrean tetap yang menunggu saat ini.' : 'Statistik sepanjang waktu.'}</p>}
      </div>
      <Async state={s}>{([st, queue]) => {
        const waiting = queue.meta.total
        const maxReason = Math.max(1, ...Object.values(st.byReason))
        return (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
              <StatCard featured label="Menunggu review" value={waiting} to="/admin/reports" note={waiting ? 'Perlu keputusan Anda' : 'Semua sudah ditinjau'} />
              <StatCard icon={FileText} label="Total masuk" value={st.submitted} />
              <StatCard icon={ShieldCheck} label="Disetujui" value={st.approved} tone="brand" />
              <StatCard icon={XCircle} label="Ditolak" value={st.rejected} tone="danger" />
            </div>
            <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
              <section>
                <div className="mb-3 flex items-center justify-between"><h2 className="text-base font-semibold text-ink">Perlu ditinjau</h2><ArrowLink to="/admin/reports" label="Buka seluruh antrean" /></div>
                {queue.items.length ? <ReportList items={queue.items} base="/admin/reports" showAuthor showPriority /> : <Empty text="Semua laporan baru sudah ditinjau." />}
              </section>
              <div className="space-y-4">
                <Card title="Alasan penolakan">
                  {!st.rejected ? <p className="text-sm text-muted">Belum ada laporan yang ditolak.</p> : (
                    <ul className="space-y-3">{Object.entries(REASON_LABEL).map(([k, label]) => (
                      <li key={k} className="text-sm">
                        <div className="flex justify-between gap-3"><span className="text-ink">{label}</span><span className="font-semibold tabular-nums text-ink">{st.byReason[k] || 0}</span></div>
                        <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-subtle"><div className="h-full rounded-full bg-danger/70" style={{ width: `${((st.byReason[k] || 0) / maxReason) * 100}%` }} /></div>
                      </li>
                    ))}</ul>
                  )}
                </Card>
                {queue.items.length > 0 && <Card title="Tag di antrean"><TagColumns items={queue.items} /></Card>}
              </div>
            </div>
          </div>
        )
      }}</Async>
    </>
  )
}

// Backend hanya menyediakan antrean (status admin_review). Laporan yang sudah disetujui dibuka dari
// Riwayat keputusan untuk diteruskan ke Pemerintah.
export function AdminReports() {
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const term = useDebounced(q.trim())
  const s = useAsync(() => getAdminQueue({ q: term, page }), [term, page])
  return (
    <>
      <PageHeader compact title="Antrean review" sub="Diurutkan dari dukungan terbanyak, lalu yang paling lama menunggu. Buka laporan untuk menyetujui atau menolaknya." />
      <Filters placeholder="Cari judul, isi, atau kode laporan..." q={q} setQ={v => { setQ(v); setPage(1) }} />
      <Async state={s}>{({ items, meta }) => !items.length ? <Empty text={term ? 'Tidak ada laporan di antrean yang cocok.' : 'Antrean kosong. Semua laporan sudah ditinjau.'} /> : (
        <>
          <ReportList showAuthor showPriority base="/admin/reports" items={items} />
          <Pager meta={meta} onPage={setPage} />
        </>
      )}</Async>
    </>
  )
}

const DECISION = {
  approved: ['Disetujui Admin', 'bg-[#E0F2FE] text-[#0369A1] ring-1 ring-[#BAE6FD]'],
  rejected: ['Ditolak', 'bg-surface text-danger ring-1 ring-danger'],
}

// Riwayat keputusan Admin (PBI-16, GET /admin/reports/history). Laporan yang disetujui tetapi belum
// diteruskan diberi penanda, karena dari sinilah Admin membukanya untuk diteruskan ke Pemerintah.
export function AdminHistory() {
  const [decision, setDecision] = useState('')
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const [range, setRange] = useState({ from: '', to: '' })
  const term = useDebounced(q.trim())
  const { from, to } = validRange(range) ? range : { from: '', to: '' }
  const s = useAsync(() => getAdminHistory({ q: term, decision, from, to, page }), [term, decision, from, to, page])
  return (
    <>
      <PageHeader compact title="Riwayat keputusan" sub="Laporan yang sudah disetujui atau ditolak Admin, terbaru di atas." />
      <Filters placeholder="Cari judul, isi, atau kode laporan..." q={q} setQ={v => { setQ(v); setPage(1) }}>
        <select value={decision} onChange={e => { setDecision(e.target.value); setPage(1) }} aria-label="Saring menurut keputusan" className="min-h-11 rounded-ctl border border-line bg-surface px-3 text-base font-medium text-ink outline-none focus:border-brand focus:ring-3 focus:ring-brand/15 sm:w-56 lg:text-sm">
          <option value="">Semua keputusan</option><option value="approved">Disetujui</option><option value="rejected">Ditolak</option>
        </select>
      </Filters>
      <DateRange className="mb-4" value={range} onChange={v => { setRange(v); setPage(1) }} />
      <Async state={s}>{({ items, meta }) => {
        if (!items.length) return <Empty text={term || decision || from || to ? 'Tidak ada keputusan yang cocok.' : 'Belum ada keputusan yang tercatat.'} />
        return (
          <>
            <ul className="space-y-3 lg:space-y-0 lg:overflow-hidden lg:rounded-card lg:bg-surface lg:shadow-card">{items.map((d, i) => {
              const [label, style] = DECISION[d.decision] || [d.decision, 'bg-slate-100 text-slate-600']
              const body = (
                <>
                  <div className="flex items-center justify-between gap-3"><p className="truncate font-mono text-xs text-muted">{d.report.code || `#${d.report.id}`}</p><span className={cx('inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold', style)}>{label}</span></div>
                  <p className="mt-1.5 text-[15px] font-semibold leading-snug text-ink lg:text-sm">{d.report.title}</p>
                  {d.decision === 'rejected' && d.reason && <p className="mt-1 text-sm text-danger">Alasan: {REASON_LABEL[d.reason] || d.reason}</p>}
                  {d.note && <p className="mt-1 text-sm text-muted">{d.note}</p>}
                  {d.decision === 'approved' && d.report.status === 'approved' && <p className="mt-1.5 text-sm font-semibold text-brand">Belum diteruskan ke Pemerintah</p>}
                  <p className="mt-1 text-xs text-muted">{d.decision === 'approved' ? 'Disetujui' : 'Ditolak'} {fmtDate(d.at)}{d.actor && ` oleh ${d.actor}`}{d.report.author && ` · Pelapor: ${d.report.author}`}</p>
                </>
              )
              const cls = cx('block rounded-card bg-surface p-4 shadow-card lg:rounded-none lg:border-0 lg:px-5 lg:py-3.5 lg:shadow-none', i > 0 && 'lg:border-t')
              return <li key={d.id}><Link to={`/admin/reports/${d.report.id}`} className={cx(cls, 'transition hover:bg-brand-50/60')}>{body}</Link></li>
            })}</ul>
            <Pager meta={meta} onPage={setPage} />
          </>
        )
      }}</Async>
    </>
  )
}

const EMPTY_ACCOUNT = { name: '', email: '', role: 'government', position: '', agency: '' }

// Akun Admin dan Pemerintah hanya bisa dibuat dari sini (SCRUM-110). Admin tidak pernah melihat atau
// mengisi password: pemilik akun membuatnya sendiri lewat tautan di email.
export function AdminAccounts() {
  const { toast } = useApp()
  const [f, setF] = useState(EMPTY_ACCOUNT)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [created, setCreated] = useState(null)
  const gov = f.role === 'government'
  const set = k => e => { setF(v => ({ ...v, [k]: e.target.value })); setErrors(v => ({ ...v, [k]: undefined })) }

  const submit = async e => {
    e.preventDefault()
    const d = Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.trim()]))
    const err = {}
    if (!d.name) err.name = 'Nama wajib diisi.'
    if (!d.email) err.email = 'Email wajib diisi.'
    if (gov && !d.position) err.position = 'Jabatan wajib diisi.'
    if (gov && !d.agency) err.agency = 'Instansi wajib diisi.'
    setErrors(err)
    if (Object.keys(err).length) return
    setBusy(true)
    try {
      setCreated(await createStaffAccount(d))
      setF(EMPTY_ACCOUNT)
      toast('Akun berhasil dibuat.')
    } catch (x) { setErrors(x.fields || {}); toast(x.message, 'error') } finally { setBusy(false) }
  }

  return (
    <>
      <PageHeader compact title="Buat akun" sub="Untuk petugas Admin dan Pemerintah. Warga mendaftar sendiri lewat halaman Daftar." />
      <div className="grid gap-4 lg:grid-cols-[minmax(0,560px)_1fr] lg:items-start">
        <Card>
          <form onSubmit={submit} noValidate className="space-y-4">
            <Field as="select" label="Peran" value={f.role} error={errors.role} onChange={set('role')}>
              <option value="government">{ROLE_LABEL.government}</option>
              <option value="admin">{ROLE_LABEL.admin}</option>
            </Field>
            <Field label="Nama lengkap" required maxLength={255} autoComplete="off" value={f.name} error={errors.name} onChange={set('name')} />
            <Field label="Email" type="email" required maxLength={255} autoComplete="off" value={f.email} error={errors.email} onChange={set('email')} hint="Tautan untuk membuat password dikirim ke alamat ini." />
            {gov && <>
              <Field label="Jabatan" required maxLength={255} placeholder="Contoh: Kepala Bidang Jalan dan Jembatan" value={f.position} error={errors.position} onChange={set('position')} />
              <Field label="Instansi" required maxLength={255} placeholder="Contoh: Dinas PU Bina Marga" value={f.agency} error={errors.agency} onChange={set('agency')} />
            </>}
            <Button type="submit" loading={busy} className="w-full sm:w-auto"><UserPlus size={16} />Buat akun</Button>
          </form>
        </Card>
        {created && (
          <div role="status" className="rounded-card bg-brand-50 p-5 text-sm text-on-brand-50">
            <p className="flex items-center gap-2 font-bold"><MailCheck size={18} className="shrink-0" aria-hidden="true" />Akun {ROLE_LABEL[created.role]} untuk {created.name} sudah dibuat</p>
            <p className="mt-2 leading-relaxed">Minta pemilik akun membuka email di <b className="break-all">{created.email}</b> dan membuat password. Tautannya berlaku 30 menit. Bila terlewat, tautan baru bisa diminta lewat "Lupa password" di halaman masuk.</p>
          </div>
        )}
      </div>
    </>
  )
}
