import { useState } from 'react'
import { Link } from 'react-router-dom'
import { FileText, ShieldCheck, XCircle, Inbox } from 'lucide-react'
import { useAsync, Async, ArrowLink, Button, Card, Empty, Filters, PageHeader, Pager, ReportList, StatCard, StatusGauge, TagColumns, cx, fmtDate } from '../components/ui'
import { USE_MOCK, getAdminHistory, getReports, getStats } from '../services'
import { REASON_LABEL } from '../constants'

const PAST_ADMIN = ['approved', 'forwarded', 'gov_approved', 'scheduled']

export function AdminDashboard() {
  const s = useAsync(() => Promise.all([getStats(), getReports()]), [])
  return (
    <>
      <PageHeader title="Ringkasan verifikasi" sub="Pantau antrean laporan yang lolos validasi AI dan keputusan Admin."
        action={<Link to="/admin/reports"><Button><Inbox size={16} />Buka antrean masuk</Button></Link>} />
      <Async state={s}>{([st, all]) => {
        const queue = all.filter(r => r.status === 'admin_review')
        const approved = PAST_ADMIN.reduce((n, k) => n + (st.by[k] || 0), 0)
        return (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
              <StatCard featured label="Menunggu review" value={st.by.admin_review || 0} to="/admin/reports" note={st.by.admin_review ? 'Perlu keputusan Anda' : 'Semua sudah ditinjau'} />
              <StatCard icon={FileText} label="Total masuk" value={st.total} />
              <StatCard icon={ShieldCheck} label="Disetujui" value={approved} tone="brand" />
              <StatCard icon={XCircle} label="Ditolak" value={st.by.rejected || 0} tone="danger" />
            </div>
            <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
              <section>
                <div className="mb-3 flex items-center justify-between"><h2 className="text-base font-semibold text-ink">Perlu ditinjau</h2><ArrowLink to="/admin/reports" label="Buka semua laporan masuk" /></div>
                {queue.length ? <ReportList items={queue} base="/admin/reports" showAuthor /> : <Empty text="Semua laporan baru sudah ditinjau." />}
              </section>
              <div className="space-y-4">
                <Card title="Progres laporan"><StatusGauge by={st.by} /></Card>
                <Card title="Laporan per tag"><TagColumns items={all} /></Card>
              </div>
            </div>
          </div>
        )
      }}</Async>
    </>
  )
}

export function AdminReports() {
  const s = useAsync(() => getReports(), [])
  const [q, setQ] = useState('')
  const [st, setSt] = useState('')
  return (
    <>
      <PageHeader compact title="Laporan masuk" sub="Buka laporan untuk meninjau detailnya, menyetujuinya, lalu meneruskannya ke Pemerintah." />
      <Filters placeholder="Cari judul atau kode laporan..." q={q} setQ={setQ} status={st} setStatus={setSt} />
      <Async state={s}>{list => <ReportList showAuthor base="/admin/reports" items={list.filter(r => (!st || r.status === st) && `${r.title} ${r.code || ''}`.toLowerCase().includes(q.toLowerCase()))} />}</Async>
    </>
  )
}

const DECISION = {
  approved: ['Disetujui Admin', 'bg-[#E0F2FE] text-[#0369A1] ring-1 ring-[#BAE6FD]'],
  rejected: ['Ditolak', 'bg-white text-danger ring-1 ring-danger'],
}

// Riwayat keputusan Admin (PBI-16, GET /admin/reports/history). Di mode API, detail laporan Admin
// masih memakai data contoh, jadi kartu riwayat tidak ditautkan ke halaman detail.
export function AdminHistory() {
  const [decision, setDecision] = useState('')
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const s = useAsync(() => getAdminHistory({ decision, page }), [decision, page])
  return (
    <>
      <PageHeader compact title="Riwayat keputusan" sub="Laporan yang sudah Anda setujui atau tolak, terbaru di atas." />
      <Filters placeholder="Cari judul atau kode laporan..." q={q} setQ={setQ}>
        <select value={decision} onChange={e => { setDecision(e.target.value); setPage(1) }} aria-label="Saring menurut keputusan" className="min-h-11 rounded-ctl border border-line bg-white px-3 text-[15px] font-medium text-ink outline-none focus:border-brand focus:ring-3 focus:ring-brand/15 sm:w-56 sm:text-sm">
          <option value="">Semua keputusan</option><option value="approved">Disetujui</option><option value="rejected">Ditolak</option>
        </select>
      </Filters>
      <Async state={s}>{({ items, meta }) => {
        const shown = items.filter(d => `${d.report.title} ${d.report.code || ''}`.toLowerCase().includes(q.toLowerCase()))
        if (!shown.length) return <Empty text={items.length ? 'Tidak ada keputusan yang cocok.' : 'Belum ada keputusan yang tercatat.'} />
        return (
          <>
            <ul className="space-y-3 lg:space-y-0 lg:overflow-hidden lg:rounded-card lg:bg-white lg:shadow-card">{shown.map((d, i) => {
              const [label, style] = DECISION[d.decision] || [d.decision, 'bg-slate-100 text-slate-600']
              const body = (
                <>
                  <div className="flex items-center justify-between gap-3"><p className="truncate font-mono text-xs text-muted">{d.report.code || `#${d.report.id}`}</p><span className={cx('inline-flex shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold', style)}>{label}</span></div>
                  <p className="mt-1.5 text-[15px] font-semibold leading-snug text-ink lg:text-sm">{d.report.title}</p>
                  {d.decision === 'rejected' && d.reason && <p className="mt-1 text-sm text-danger">Alasan: {REASON_LABEL[d.reason] || d.reason}</p>}
                  {d.note && <p className="mt-1 text-sm text-muted">{d.note}</p>}
                  <p className="mt-1 text-xs text-muted">{d.decision === 'approved' ? 'Disetujui' : 'Ditolak'} {fmtDate(d.at)}{d.actor && ` oleh ${d.actor}`}{d.report.author && ` · Pelapor: ${d.report.author}`}</p>
                </>
              )
              const cls = cx('block rounded-card bg-white p-4 shadow-card lg:rounded-none lg:border-0 lg:px-5 lg:py-3.5 lg:shadow-none', i > 0 && 'lg:border-t')
              return <li key={d.id}>{USE_MOCK ? <Link to={`/admin/reports/${d.report.id}`} className={cx(cls, 'transition hover:bg-brand-50/60')}>{body}</Link> : <div className={cls}>{body}</div>}</li>
            })}</ul>
            <Pager meta={meta} onPage={setPage} />
          </>
        )
      }}</Async>
    </>
  )
}
