import { useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowRight, CalendarPlus, ChevronRight, MapPin } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, useDebounced, Async, Button, Card, Empty, Modal, PageHeader, Pager, ReportList, SearchField, Segmented, StatusBadge, Thumb, Urgency, cx, fmtDate, fmtDateTime, isLate, waitText } from '../components/ui'
import ScheduleForm from '../components/ScheduleForm'
import { getAudit, getGovOverview, getGovQueue, getGovReports } from '../services'

const detailLink = id => `/government/reports/${id}`
const PANEL = 'rounded-card bg-surface p-4 shadow-card sm:p-5'
const HEAD = 'text-lg font-extrabold text-ink'
const MORE = 'shrink-0 text-sm font-bold text-brand hover:underline'

function ToSign({ items }) {
  const [first, ...rest] = items
  return (
    <section aria-labelledby="dash-sign" className={PANEL}>
      <div className="mb-4 flex items-center justify-between gap-3"><h2 id="dash-sign" className={HEAD}>Perlu disahkan</h2>{first && <Link to="/government/verified-reports" className={MORE}>Lihat semua</Link>}</div>
      {!first ? <p className="py-8 text-center text-sm text-muted">Tidak ada laporan yang menunggu pengesahan.</p> : (
        <>
          <Link to={detailLink(first.id)} className="group flex flex-col gap-4 rounded-2xl bg-subtle p-3.5 transition hover:bg-brand-50/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand sm:flex-row">
            <Thumb report={first} className="h-44 w-full sm:w-2/5" />
            <span className="flex min-w-0 flex-1 flex-col gap-2 py-1">
              {first.forwardedAt && <span className={cx('self-start rounded-full px-2.5 py-1 text-xs font-bold', isLate(first.forwardedAt) ? 'bg-sun-50 text-on-sun-50' : 'bg-surface text-muted')}>Menunggu {waitText(first.forwardedAt)}</span>}
              <span className="text-lg font-extrabold leading-snug tracking-tight text-ink group-hover:text-brand sm:text-xl">{first.title}</span>
              {first.location && <span className="flex items-start gap-1.5 text-sm text-muted"><MapPin size={15} className="mt-0.5 shrink-0" aria-hidden="true" />{first.location}</span>}
              <span className="mt-auto flex flex-wrap gap-x-4 gap-y-1 text-sm font-semibold text-ink"><Urgency level={first.criticality} /><span>{first.likesCount} dukungan</span></span>
            </span>
          </Link>
          <ul className="mt-3 space-y-1">{rest.map(r => (
            <li key={r.id}>
              <Link to={detailLink(r.id)} className="group flex items-center gap-3.5 rounded-2xl px-2 py-2.5 transition hover:bg-subtle focus:outline-none focus-visible:ring-2 focus-visible:ring-brand sm:px-3.5">
                <Thumb report={r} className="h-14 w-[68px]" />
                <span className="min-w-0 flex-1">
                  <span className="block text-[15px] font-bold leading-snug text-ink group-hover:text-brand">{r.title}</span>
                  <span className="mt-1 flex flex-wrap gap-x-3.5 gap-y-0.5 text-[13px] text-muted"><Urgency level={r.criticality} /><span>{r.likesCount} dukungan</span>{r.forwardedAt && <span className={cx(isLate(r.forwardedAt) && 'font-semibold text-on-sun-50')}>Menunggu {waitText(r.forwardedAt)}</span>}</span>
                </span>
                <ChevronRight size={18} className="shrink-0 text-muted" aria-hidden="true" />
              </Link>
            </li>
          ))}</ul>
        </>
      )}
    </section>
  )
}

function ToSchedule({ items, total }) {
  if (!total) return null
  return (
    <section aria-labelledby="dash-schedule" className={PANEL}>
      <div className="mb-1 flex items-center justify-between gap-3"><h2 id="dash-schedule" className={HEAD}>Perlu dijadwalkan</h2>{total > items.length && <Link to="/government/schedules" className={MORE}>Lihat semua ({total})</Link>}</div>
      <ul className="divide-y divide-line">{items.map(r => (
        <li key={r.id} className="flex flex-col gap-3 py-3.5 last:pb-0 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
          <span className="min-w-0"><Link to={detailLink(r.id)} className="block text-[15px] font-bold leading-snug text-ink hover:text-brand">{r.title}</Link>{r.location && <span className="mt-0.5 block text-[13px] text-muted">{r.location}</span>}</span>
          <Link to={detailLink(r.id)} aria-label={`Tetapkan jadwal ${r.title}`} className="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-full border border-brand/30 bg-surface px-5 text-sm font-semibold text-ink transition hover:border-brand hover:bg-brand-50 hover:text-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"><CalendarPlus size={16} aria-hidden="true" />Tetapkan jadwal</Link>
        </li>
      ))}</ul>
    </section>
  )
}

const localDay = d => new Date(`${d}T00:00:00`)
const shortDate = d => localDay(d).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })
// "Mulai 6 hari lagi", atau "Berlangsung" bila hari ini sudah masuk rentang pekerjaan.
function workState({ date, endDate }) {
  const days = Math.round((localDay(date) - new Date().setHours(0, 0, 0, 0)) / 864e5)
  if (days <= 0) return { on: true, text: `Berlangsung${endDate ? `, selesai ${shortDate(endDate)}` : ''}` }
  return { on: false, text: days === 1 ? 'Mulai besok' : `Mulai ${days} hari lagi` }
}
function Upcoming({ items }) {
  return (
    <section aria-labelledby="dash-work" className={PANEL}>
      <div className="mb-4 flex items-center justify-between gap-3"><h2 id="dash-work" className={HEAD}>Pekerjaan terdekat</h2><Link to="/government/schedules" className={MORE}>Buka jadwal</Link></div>
      {!items.length ? <p className="py-4 text-sm text-muted">Belum ada pekerjaan yang akan datang.</p> : (
        <ul className="space-y-4">{items.slice(0, 4).map(r => {
          const { on, text } = workState(r.schedule), d = localDay(r.schedule.date)
          return (
            <li key={r.id}>
              <Link to={detailLink(r.id)} className="group flex items-center gap-3.5 rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                <span className={cx('flex h-14 w-[52px] shrink-0 flex-col items-center justify-center gap-0.5 rounded-2xl', on ? 'bg-panel text-white' : 'bg-subtle text-ink')}><b className="text-lg font-extrabold leading-none">{d.getDate()}</b><span className="text-xs font-semibold">{d.toLocaleDateString('id-ID', { month: 'short' })}</span></span>
                <span className="min-w-0 space-y-0.5 text-[13px]">
                  <span className="block text-sm font-bold leading-snug text-ink group-hover:text-brand">{r.title}</span>
                  <span className="block text-muted">{r.schedule.executor}</span>
                  <span className={cx('block font-bold', on ? 'text-brand' : 'text-muted')}>{text}</span>
                </span>
              </Link>
            </li>
          )
        })}</ul>
      )}
    </section>
  )
}

const POSITIONS = [['scheduled', 'Sudah terjadwal', 'bg-brand'], ['gov_approved', 'Disahkan, belum terjadwal', 'bg-brand-2'], ['forwarded', 'Menunggu pengesahan', 'bg-sun']]
function Positions({ by }) {
  const total = POSITIONS.reduce((n, [k]) => n + by[k], 0)
  return (
    <section aria-labelledby="dash-positions" className={PANEL}>
      <h2 id="dash-positions" className={HEAD}>Posisi semua laporan</h2>
      <p className="mt-1 text-sm text-muted">{total ? `${total} laporan sudah diteruskan ke Anda.` : 'Belum ada laporan yang diteruskan ke Anda.'}</p>
      {total > 0 && <div className="mt-4 flex h-3.5 gap-[3px] overflow-hidden rounded-full" aria-hidden="true">{POSITIONS.map(([k, , color]) => by[k] > 0 && <span key={k} className={cx('min-w-2 rounded-[4px]', color)} style={{ flexGrow: by[k] }} />)}</div>}
      <ul className="mt-4 space-y-3">{POSITIONS.map(([k, label, color]) => <li key={k} className="flex items-center justify-between gap-3 text-sm text-ink"><span className="flex items-center gap-2.5"><span className={cx('h-3 w-3 rounded-[4px]', color)} aria-hidden="true" />{label}</span><b className="text-base font-extrabold tabular-nums">{by[k]}</b></li>)}</ul>
    </section>
  )
}

// Yang harus dikerjakan tampil lebih dulu: pengesahan, lalu penjadwalan.
export function GovDashboard() {
  const s = useAsync(() => getGovOverview(), [])
  return (
    <Async state={s}>{({ by, queue, approved, upcoming }) => {
      const first = queue[0]
      const title = by.forwarded ? `${by.forwarded} laporan menunggu pengesahan Anda` : by.gov_approved ? `${by.gov_approved} laporan menunggu jadwal` : 'Semua laporan sudah ditangani'
      const sub = by.forwarded && by.gov_approved ? `${by.gov_approved} laporan lain sudah disahkan dan tinggal dijadwalkan.`
        : by.forwarded ? 'Diurutkan dari urgensi tertinggi, lalu dukungan terbanyak.'
          : by.gov_approved ? 'Semua laporan yang masuk sudah disahkan.' : 'Laporan baru muncul di sini setelah diteruskan Admin.'
      return (
        <>
          <PageHeader title={title} sub={sub} action={first && <Link to={detailLink(first.id)}><Button className="min-h-12 text-[15px]">Mulai mengesahkan<ArrowRight size={17} /></Button></Link>} />
          <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px] xl:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
            <div className="min-w-0 space-y-4"><ToSign items={queue} /><ToSchedule items={approved} total={by.gov_approved} /></div>
            <div className="min-w-0 space-y-4"><Upcoming items={upcoming} /><Positions by={by} /></div>
          </div>
        </>
      )
    }}</Async>
  )
}

export function GovVerified() {
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const term = useDebounced(q.trim())
  const s = useAsync(() => getGovQueue({ q: term, page }), [term, page])
  return (
    <>
      <PageHeader compact title="Laporan terverifikasi" sub="Diurutkan dari urgensi tertinggi, lalu dukungan terbanyak. Buka laporan untuk mengesahkannya dengan tanda tangan digital." />
      <SearchField className="mb-4" placeholder="Cari judul, isi, atau kode laporan" value={q} onChange={v => { setQ(v); setPage(1) }} />
      <Async state={s}>{({ items, meta }) => !items.length ? <Empty text={term ? 'Tidak ada laporan menunggu pengesahan yang cocok.' : 'Tidak ada laporan yang menunggu pengesahan.'} /> : (
        <>
          <ReportList showAuthor showPriority base="/government/reports" items={items} />
          <Pager meta={meta} onPage={setPage} />
        </>
      )}</Async>
    </>
  )
}

// Dua daftar terpisah supaya masing-masing bisa berhalaman.
const SCHEDULE_TABS = [['gov_approved', 'Perlu dijadwalkan'], ['scheduled', 'Sudah dijadwalkan']]

export function Schedules() {
  const { toast } = useApp()
  const [tab, setTab] = useState('gov_approved')
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const term = useDebounced(q.trim())
  const s = useAsync(() => getGovReports({ q: term, status: tab, page }), [term, tab, page])
  const [m, setM] = useState(null)
  const saved = () => {
    toast('Jadwal tersimpan.'); setM(null)
    // Laporan yang baru dijadwalkan pindah ke daftar sebelah; halaman terakhir bisa jadi kosong.
    if (!m.schedule && page > 1 && s.data?.items.length === 1) setPage(page - 1)
    else s.reload()
  }

  return (
    <>
      <PageHeader compact title="Penjadwalan pekerjaan" sub="Jadwalkan laporan yang sudah disahkan. Jadwal tidak dapat dihapus, dan setiap perubahan tanggal dicatat beserta alasannya." />
      <Segmented label="Daftar jadwal" options={SCHEDULE_TABS} value={tab} onChange={v => { setTab(v); setPage(1) }} className="mb-3 sm:w-fit" />
      <SearchField className="mb-4" placeholder="Cari judul, isi, atau kode laporan" value={q} onChange={v => { setQ(v); setPage(1) }} />
      <Async state={s}>{({ items, meta }) => !items.length ? <Empty text={term ? 'Tidak ada laporan yang cocok.' : tab === 'scheduled' ? 'Belum ada pekerjaan yang dijadwalkan.' : 'Tidak ada laporan yang menunggu dijadwalkan.'} /> : (<>
        <div className="space-y-3 lg:space-y-0 lg:divide-y lg:divide-line lg:overflow-hidden lg:rounded-card lg:bg-surface lg:shadow-card">
          {items.map(r => (
            <div key={r.id} className="rounded-card bg-surface p-4 shadow-card lg:flex lg:items-center lg:justify-between lg:gap-4 lg:rounded-none lg:border-0 lg:shadow-none">
              <div className="min-w-0">
                <div className="flex items-center justify-between gap-3 lg:justify-start"><StatusBadge status={r.status} />{r.schedule && <span className="text-[13px] font-medium text-muted">{fmtDate(r.schedule.date)}{r.schedule.endDate && ` s.d. ${fmtDate(r.schedule.endDate)}`}</span>}</div>
                <Link to={`/government/reports/${r.id}`} className="mt-2 block text-[15px] font-semibold text-ink hover:text-brand lg:text-sm">{r.title}</Link>
                <p className="mt-1 text-sm text-muted">{r.schedule ? `Pelaksana: ${r.schedule.executor}` : 'Belum dijadwalkan'}</p>
              </div>
              <Button variant={r.schedule ? 'outline' : 'primary'} className="mt-3 w-full shrink-0 lg:mt-0 lg:w-auto" onClick={() => setM(r)}>{r.schedule ? 'Geser jadwal' : 'Tetapkan jadwal'}</Button>
            </div>
          ))}
        </div>
        <Pager meta={meta} onPage={setPage} />
      </>)}</Async>
      <Modal open={!!m} title={m?.schedule ? 'Geser jadwal' : 'Jadwalkan pekerjaan'} onClose={() => setM(null)}>{m && <ScheduleForm report={m} onSaved={saved} onCancel={() => setM(null)} />}</Modal>
    </>
  )
}

const dates = (a, b) => `${fmtDate(a)} s.d. ${fmtDate(b)}`
function AuditAction({ entry: a }) {
  return a.moved
    ? <>Jadwal digeser dari {dates(a.oldDate, a.oldEndDate)} ke {dates(a.date, a.endDate)}. Alasan: {a.reason}</>
    : <>Pekerjaan dijadwalkan {dates(a.date, a.endDate)}, pelaksana {a.executor}.</>
}

// Audit log PBI-22: penetapan jadwal dan setiap perubahan tanggal beserta alasannya, terbaru di atas.
export function AuditLog() {
  const [page, setPage] = useState(1)
  const s = useAsync(() => getAudit({ page }), [page])
  const link = a => <Link to={`/government/reports/${a.reportId}`} className="font-medium text-ink hover:text-brand">{a.title}<span className="block font-mono text-xs font-normal text-muted">{a.code || `#${a.reportId}`}</span></Link>
  return (
    <>
      <PageHeader compact title="Audit log" sub="Catatan penetapan dan perubahan jadwal pekerjaan. Log bersifat permanen dan tidak dapat diubah atau dihapus." />
      <Async state={s}>{({ items, meta }) => !items.length ? <Empty text="Belum ada aktivitas tercatat. Jadwalkan laporan untuk melihat log di sini." /> : (<>
        <Card title="Riwayat audit" className="lg:hidden">
          <ul className="space-y-2">{items.map(a => (
            <li key={a.id} className="rounded-ctl bg-subtle p-3 text-sm"><p className="mb-1 text-[13px] font-semibold text-ink">{fmtDateTime(a.at)} · {a.actor}</p>{link(a)}<p className="mt-1 text-muted"><AuditAction entry={a} /></p></li>
          ))}</ul>
        </Card>
        <Card className="hidden overflow-x-auto !p-0 lg:block">
          <table className="w-full text-left text-sm">
            <thead className="bg-subtle text-muted"><tr><th className="p-3">Waktu</th><th className="p-3">Petugas</th><th className="p-3">Laporan</th><th className="p-3">Tindakan</th></tr></thead>
            <tbody className="divide-y divide-line">{items.map(a => (
              <tr key={a.id}><td className="whitespace-nowrap p-3">{fmtDateTime(a.at)}</td><td className="p-3">{a.actor}</td><td className="p-3">{link(a)}</td><td className="p-3"><AuditAction entry={a} /></td></tr>
            ))}</tbody>
          </table>
        </Card>
        <Pager meta={meta} onPage={setPage} unit="catatan" />
      </>)}</Async>
    </>
  )
}
