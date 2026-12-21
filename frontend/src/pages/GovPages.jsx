import { useState } from 'react'
import { Link } from 'react-router-dom'
import { BadgeCheck, CalendarCheck, Send } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, useDebounced, Async, ArrowLink, Button, Card, Empty, Field, Filters, Modal, PageHeader, Pager, ReportList, StatCard, StatusBadge, StatusGauge, cx, fmtDate, fmtDateTime } from '../components/ui'
import { getAudit, getGovOverview, getGovQueue, getGovReports, saveSchedule } from '../services'

export function GovDashboard() {
  const s = useAsync(() => getGovOverview(), [])
  return (
    <>
      <PageHeader title="Dashboard Pemerintah" sub="Ringkasan laporan terverifikasi Admin yang siap disahkan dan dijadwalkan."
        action={<Link to="/government/verified-reports"><Button><BadgeCheck size={16} />Laporan terverifikasi</Button></Link>} />
      <Async state={s}>{({ by, queue, upcoming }) => {
        const total = (by.forwarded || 0) + (by.gov_approved || 0) + (by.scheduled || 0)
        return (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
              <StatCard featured label="Perlu pengesahan" value={by.forwarded || 0} to="/government/verified-reports" note={by.forwarded ? 'Menunggu tanda tangan Anda' : 'Tidak ada antrean'} />
              <StatCard icon={Send} label="Diteruskan" value={total} />
              <StatCard icon={BadgeCheck} label="Disahkan" value={by.gov_approved || 0} tone="brand" />
              <StatCard icon={CalendarCheck} label="Terjadwal" value={by.scheduled || 0} tone="brand" />
            </div>
            <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
              <div className="space-y-4">
                <section>
                  <div className="mb-3 flex items-center justify-between"><h2 className="text-base font-semibold text-ink">Perlu pengesahan</h2><ArrowLink to="/government/verified-reports" label="Buka laporan terverifikasi" /></div>
                  {queue.length ? <ReportList items={queue} base="/government/reports" showAuthor showPriority /> : <Empty text="Tidak ada laporan yang menunggu persetujuan." />}
                </section>
                <section>
                  <div className="mb-3 flex items-center justify-between"><h2 className="text-base font-semibold text-ink">Jadwal pekerjaan</h2><ArrowLink to="/government/schedules" label="Buka penjadwalan" /></div>
                  {upcoming.length ? <div className="space-y-3 lg:space-y-1 lg:overflow-hidden lg:rounded-card lg:bg-surface lg:p-2 lg:shadow-card">{upcoming.map(r => {
                    const d = new Date(r.schedule.date + 'T00:00:00')
                    return <Link key={r.id} to={`/government/reports/${r.id}`} className="flex items-center gap-4 rounded-card bg-surface p-4 shadow-card transition hover:bg-subtle lg:rounded-2xl lg:px-3 lg:py-3 lg:shadow-none">
                      <div className="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-2xl bg-panel text-white"><span className="text-base font-bold leading-none">{d.getDate()}</span><span className="text-[11px] font-semibold text-panel-muted">{d.toLocaleDateString('id-ID', { month: 'short' })}</span></div>
                      <div className="min-w-0"><p className="truncate text-sm font-semibold text-ink">{r.title}</p><p className="truncate text-xs text-muted">{r.schedule.executor}{r.schedule.endDate && `, sampai ${fmtDate(r.schedule.endDate)}`}</p></div>
                    </Link>
                  })}</div> : <Empty text={by.scheduled ? 'Semua pekerjaan terjadwal sudah melewati target selesainya.' : 'Belum ada pekerjaan yang dijadwalkan.'} />}
                </section>
              </div>
              <Card title="Progres laporan" className="self-start"><StatusGauge by={by} /></Card>
            </div>
          </div>
        )
      }}</Async>
    </>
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
      <Filters placeholder="Cari judul, isi, atau kode laporan..." q={q} setQ={v => { setQ(v); setPage(1) }} />
      <Async state={s}>{({ items, meta }) => !items.length ? <Empty text={term ? 'Tidak ada laporan menunggu pengesahan yang cocok.' : 'Tidak ada laporan yang menunggu pengesahan.'} /> : (
        <>
          <ReportList showAuthor showPriority base="/government/reports" items={items} />
          <Pager meta={meta} onPage={setPage} />
        </>
      )}</Async>
    </>
  )
}

const todayLocal = () => new Date().toLocaleDateString('en-CA')
// Dua daftar terpisah supaya masing-masing bisa berhalaman.
const SCHEDULE_TABS = [['gov_approved', 'Perlu dijadwalkan'], ['scheduled', 'Sudah dijadwalkan']]
const EMPTY_FORM = { date: '', endDate: '', executor: '', note: '', reason: '' }

// Jadwal baru (POST) butuh tanggal mulai, target selesai, dan pelaksana. Jadwal yang sudah ada hanya
// bisa digeser tanggalnya dengan alasan (PATCH); jadwal tidak dapat dihapus.
export function Schedules() {
  const { toast } = useApp()
  const [tab, setTab] = useState('gov_approved')
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const term = useDebounced(q.trim())
  const s = useAsync(() => getGovReports({ q: term, status: tab, page }), [term, tab, page])
  const [m, setM] = useState(null)
  const [f, setF] = useState(EMPTY_FORM)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = k => e => setF(v => ({ ...v, [k]: e.target.value }))
  const open = r => { setM(r); setErrors({}); setF(r.schedule ? { ...EMPTY_FORM, date: r.schedule.date, endDate: r.schedule.endDate || '' } : EMPTY_FORM) }

  const save = async () => {
    const e = {}
    if (!f.date) e.date = 'Pilih tanggal mulai.'
    else if (!m.schedule && f.date < todayLocal()) e.date = 'Tanggal mulai tidak boleh di masa lalu.'
    if (!f.endDate) e.endDate = 'Pilih target selesai.'
    else if (f.date && f.endDate < f.date) e.endDate = 'Target selesai tidak boleh sebelum tanggal mulai.'
    if (!m.schedule && !f.executor.trim()) e.executor = 'Nama pelaksana wajib diisi.'
    if (m.schedule && !f.reason.trim()) e.reason = 'Alasan perubahan wajib diisi.'
    setErrors(e)
    if (Object.keys(e).length) return
    setBusy(true)
    try {
      await saveSchedule(m.id, { date: f.date, endDate: f.endDate, executor: f.executor.trim(), note: f.note.trim(), reason: f.reason.trim() }, m.schedule)
      toast('Jadwal tersimpan.'); setM(null)
      // Laporan yang baru dijadwalkan pindah ke daftar sebelah; halaman terakhir bisa jadi kosong.
      if (!m.schedule && page > 1 && s.data?.items.length === 1) setPage(page - 1)
      else s.reload()
    } catch (err) { setErrors(err.fields || {}); toast(err.message, 'error') } finally { setBusy(false) }
  }

  return (
    <>
      <PageHeader compact title="Penjadwalan pekerjaan" sub="Jadwalkan laporan yang sudah disahkan. Jadwal tidak dapat dihapus, dan setiap perubahan tanggal dicatat beserta alasannya." />
      <div role="group" aria-label="Daftar jadwal" className="mb-3 flex rounded-full bg-quiet p-1 sm:inline-flex">
        {SCHEDULE_TABS.map(([v, label]) => (
          <button key={v} type="button" aria-pressed={tab === v} onClick={() => { setTab(v); setPage(1) }} className={cx('min-h-10 flex-1 rounded-full px-4 text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand sm:flex-none', tab === v ? 'bg-surface font-bold text-ink shadow-card' : 'font-semibold text-on-quiet hover:text-ink')}>{label}</button>
        ))}
      </div>
      <Filters placeholder="Cari judul, isi, atau kode laporan..." q={q} setQ={v => { setQ(v); setPage(1) }} />
      <Async state={s}>{({ items, meta }) => !items.length ? <Empty text={term ? 'Tidak ada laporan yang cocok.' : tab === 'scheduled' ? 'Belum ada pekerjaan yang dijadwalkan.' : 'Tidak ada laporan yang menunggu dijadwalkan.'} /> : (<>
        <div className="space-y-3 lg:space-y-0 lg:divide-y lg:divide-line lg:overflow-hidden lg:rounded-card lg:bg-surface lg:shadow-card">
          {items.map(r => (
            <div key={r.id} className="rounded-card bg-surface p-4 shadow-card lg:flex lg:items-center lg:justify-between lg:gap-4 lg:rounded-none lg:border-0 lg:shadow-none">
              <div className="min-w-0">
                <div className="flex items-center justify-between gap-3 lg:justify-start"><StatusBadge status={r.status} />{r.schedule && <span className="text-[13px] font-medium text-muted">{fmtDate(r.schedule.date)}{r.schedule.endDate && ` s.d. ${fmtDate(r.schedule.endDate)}`}</span>}</div>
                <Link to={`/government/reports/${r.id}`} className="mt-2 block text-[15px] font-semibold text-ink hover:text-brand lg:text-sm">{r.title}</Link>
                <p className="mt-1 text-sm text-muted">{r.schedule ? `Pelaksana: ${r.schedule.executor}` : 'Belum dijadwalkan'}</p>
              </div>
              <Button variant={r.schedule ? 'outline' : 'primary'} className="mt-3 w-full shrink-0 lg:mt-0 lg:w-auto" onClick={() => open(r)}>{r.schedule ? 'Geser jadwal' : 'Tetapkan jadwal'}</Button>
            </div>
          ))}
        </div>
        <Pager meta={meta} onPage={setPage} />
      </>)}</Async>
      <Modal open={!!m} title={m?.schedule ? 'Geser jadwal' : 'Jadwalkan pekerjaan'} onClose={() => setM(null)}>
        <div className="space-y-3">
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="Tanggal mulai" type="date" value={f.date} error={errors.date || errors.start_date} onChange={set('date')} />
            <Field label="Target selesai" type="date" value={f.endDate} error={errors.endDate || errors.target_end_date} onChange={set('endDate')} />
          </div>
          {m?.schedule ? (
            <Field label="Alasan perubahan" as="textarea" rows={3} maxLength={1000} value={f.reason} error={errors.reason} onChange={set('reason')} />
          ) : (
            <>
              <Field label="Pelaksana" placeholder="Contoh: Dinas PU Bina Marga" maxLength={150} value={f.executor} error={errors.executor || errors.executor_name} onChange={set('executor')} />
              <Field label="Catatan pekerjaan (opsional)" as="textarea" rows={3} maxLength={1000} value={f.note} error={errors.note} onChange={set('note')} />
            </>
          )}
          <div className="flex justify-end gap-2"><Button variant="outline" onClick={() => setM(null)}>Batal</Button><Button loading={busy} onClick={save}>Simpan jadwal</Button></div>
        </div>
      </Modal>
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
