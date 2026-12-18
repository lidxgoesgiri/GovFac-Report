import { useState } from 'react'
import { Link } from 'react-router-dom'
import { FileText, ShieldCheck, XCircle, Inbox } from 'lucide-react'
import { useAsync, Async, ArrowLink, Button, Card, Empty, Filters, PageHeader, Pager, ReportList, StatCard, TagColumns, cx, fmtDate } from '../components/ui'
import { getAdminHistory, getAdminQueue, getAdminStats } from '../services'
import { REASON_LABEL } from '../constants'

// Statistik dari GET /admin/stats (bisa dibatasi rentang tanggal, PBI-13), antrean dari GET /admin/reports/queue.
// Rentang hanya memengaruhi statistik keputusan; jumlah antrean selalu yang menunggu saat ini.
export function AdminDashboard() {
  const [range, setRange] = useState({ from: '', to: '' })
  const valid = !range.from || !range.to || range.from <= range.to
  const s = useAsync(() => Promise.all([getAdminStats(valid ? range : {}), getAdminQueue({ perPage: 5 })]), [range.from, range.to])
  const dateCls = 'min-h-11 rounded-ctl border border-line bg-surface px-3 text-base text-ink outline-none focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-sm'
  return (
    <>
      <PageHeader title="Ringkasan verifikasi" sub="Pantau antrean laporan yang lolos validasi AI dan keputusan Admin."
        action={<Link to="/admin/reports"><Button><Inbox size={16} />Buka antrean</Button></Link>} />
      <div className="mb-4 flex flex-wrap items-end gap-2">
        <label className="text-[13px]"><span className="mb-1 block font-semibold text-ink">Dari</span><input type="date" value={range.from} max={range.to || undefined} onChange={e => setRange(r => ({ ...r, from: e.target.value }))} className={dateCls} /></label>
        <label className="text-[13px]"><span className="mb-1 block font-semibold text-ink">Sampai</span><input type="date" value={range.to} min={range.from || undefined} onChange={e => setRange(r => ({ ...r, to: e.target.value }))} className={dateCls} /></label>
        {(range.from || range.to) && <Button variant="outline" onClick={() => setRange({ from: '', to: '' })}>Semua waktu</Button>}
        <p className="w-full text-xs text-muted">{!valid ? 'Tanggal "Dari" harus sebelum "Sampai".' : range.from || range.to ? 'Statistik keputusan dibatasi rentang ini. Jumlah antrean tetap yang menunggu saat ini.' : 'Statistik sepanjang waktu.'}</p>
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
                {queue.items.length ? <ReportList items={queue.items} base="/admin/reports" showAuthor /> : <Empty text="Semua laporan baru sudah ditinjau." />}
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
  const s = useAsync(() => getAdminQueue({ page }), [page])
  return (
    <>
      <PageHeader compact title="Antrean review" sub="Laporan yang lolos validasi AI dan menunggu keputusan Anda. Buka laporan untuk menyetujui atau menolaknya." />
      <Filters placeholder="Cari judul atau kode laporan..." q={q} setQ={setQ} />
      <Async state={s}>{({ items, meta }) => !items.length ? <Empty text="Antrean kosong. Semua laporan sudah ditinjau." /> : (
        <>
          <ReportList showAuthor base="/admin/reports" items={items.filter(r => `${r.title} ${r.code || ''}`.toLowerCase().includes(q.toLowerCase()))} />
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
  const s = useAsync(() => getAdminHistory({ decision, page }), [decision, page])
  return (
    <>
      <PageHeader compact title="Riwayat keputusan" sub="Laporan yang sudah Anda setujui atau tolak, terbaru di atas." />
      <Filters placeholder="Cari judul atau kode laporan..." q={q} setQ={setQ}>
        <select value={decision} onChange={e => { setDecision(e.target.value); setPage(1) }} aria-label="Saring menurut keputusan" className="min-h-11 rounded-ctl border border-line bg-surface px-3 text-base font-medium text-ink outline-none focus:border-brand focus:ring-3 focus:ring-brand/15 sm:w-56 lg:text-sm">
          <option value="">Semua keputusan</option><option value="approved">Disetujui</option><option value="rejected">Ditolak</option>
        </select>
      </Filters>
      <Async state={s}>{({ items, meta }) => {
        const shown = items.filter(d => `${d.report.title} ${d.report.code || ''}`.toLowerCase().includes(q.toLowerCase()))
        if (!shown.length) return <Empty text={items.length ? 'Tidak ada keputusan yang cocok.' : 'Belum ada keputusan yang tercatat.'} />
        return (
          <>
            <ul className="space-y-3 lg:space-y-0 lg:overflow-hidden lg:rounded-card lg:bg-surface lg:shadow-card">{shown.map((d, i) => {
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
