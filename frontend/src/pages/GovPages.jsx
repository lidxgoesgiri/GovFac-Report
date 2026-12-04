import { useState } from 'react'
import { Link } from 'react-router-dom'
import { BadgeCheck, CalendarCheck, Send } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, ArrowLink, Button, Card, Empty, Field, Filters, Modal, PageHeader, ReportList, StatCard, StatusBadge, StatusGauge, fmtDate } from '../components/ui'
import { getAudit, getReports, updateReport } from '../services'
import { GOV_STATUSES } from '../constants'

export function GovDashboard() {
  const s = useAsync(() => getReports({ statuses: GOV_STATUSES }), [])
  return (
    <>
      <PageHeader title="Dashboard Pemerintah" sub="Ringkasan laporan terverifikasi Admin yang siap disahkan dan dijadwalkan."
        action={<Link to="/government/verified-reports"><Button><BadgeCheck size={16} />Laporan terverifikasi</Button></Link>} />
      <Async state={s}>{list => {
        const by = {}
        list.forEach(r => { by[r.status] = (by[r.status] || 0) + 1 })
        const queue = list.filter(r => r.status === 'forwarded')
        const upcoming = list.filter(r => r.schedule).sort((a, b) => a.schedule.date.localeCompare(b.schedule.date))
        return (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
              <StatCard featured label="Perlu pengesahan" value={by.forwarded || 0} to="/government/verified-reports" note={by.forwarded ? 'Menunggu tanda tangan Anda' : 'Tidak ada antrean'} />
              <StatCard icon={Send} label="Diteruskan" value={list.length} />
              <StatCard icon={BadgeCheck} label="Disetujui" value={by.gov_approved || 0} tone="brand" />
              <StatCard icon={CalendarCheck} label="Terjadwal" value={by.scheduled || 0} tone="brand" />
            </div>
            <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
              <div className="space-y-4">
                <section>
                  <div className="mb-3 flex items-center justify-between"><h2 className="text-base font-semibold text-ink">Perlu pengesahan</h2><ArrowLink to="/government/verified-reports" label="Buka laporan terverifikasi" /></div>
                  {queue.length ? <ReportList items={queue} base="/government/reports" showAuthor /> : <Empty text="Tidak ada laporan yang menunggu persetujuan." />}
                </section>
                <section>
                  <div className="mb-3 flex items-center justify-between"><h2 className="text-base font-semibold text-ink">Jadwal pekerjaan</h2><ArrowLink to="/government/schedules" label="Buka penjadwalan" /></div>
                  {upcoming.length ? <div className="space-y-3 lg:space-y-1 lg:overflow-hidden lg:rounded-card lg:bg-white lg:p-2 lg:shadow-card">{upcoming.map(r => {
                    const d = new Date(r.schedule.date + 'T00:00:00')
                    return <Link key={r.id} to={`/government/reports/${r.id}`} className="flex items-center gap-4 rounded-card bg-white p-4 shadow-card transition hover:bg-subtle lg:rounded-2xl lg:px-3 lg:py-3 lg:shadow-none">
                      <div className="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-2xl bg-panel text-white"><span className="text-base font-bold leading-none">{d.getDate()}</span><span className="text-[11px] font-semibold text-panel-muted">{d.toLocaleDateString('id-ID', { month: 'short' })}</span></div>
                      <div className="min-w-0"><p className="truncate text-sm font-semibold text-ink">{r.title}</p><p className="truncate text-xs text-muted">{r.schedule.note}</p></div>
                    </Link>
                  })}</div> : <Empty text="Belum ada pekerjaan yang dijadwalkan." />}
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
  const s = useAsync(() => getReports({ statuses: ['forwarded'] }), [])
  const [q, setQ] = useState('')
  return (
    <>
      <PageHeader compact title="Laporan terverifikasi" sub="Buka laporan untuk mengesahkannya dengan tanda tangan digital." />
      <Filters placeholder="Cari judul atau kode laporan..." q={q} setQ={setQ} />
      <Async state={s}>{list => <ReportList showAuthor base="/government/reports" items={list.filter(r => `${r.title} ${r.code || ''}`.toLowerCase().includes(q.toLowerCase()))} />}</Async>
    </>
  )
}

export function Schedules() {
  const { user, toast } = useApp()
  const s = useAsync(() => getReports({ statuses: ['gov_approved', 'scheduled'] }), [])
  const [m, setM] = useState(null)
  const [date, setDate] = useState('')
  const [note, setNote] = useState('')
  const [busy, setBusy] = useState(false)
  const open = r => { setM(r); setDate(r.schedule?.date || ''); setNote('') }

  const save = async () => {
    if (!date || date < new Date().toISOString().slice(0, 10)) return toast('Pilih tanggal yang valid (tidak di masa lalu).', 'error')
    if (!note.trim()) return toast(m.schedule ? 'Alasan perubahan wajib diisi.' : 'Catatan pekerjaan wajib diisi.', 'error')
    setBusy(true)
    try {
      await updateReport(m.id, { status: 'scheduled', schedule: { date, note } },
        m.schedule ? `Jadwal diubah ke ${date}. Alasan: ${note}` : `Pekerjaan dijadwalkan pada ${date}. Catatan: ${note}`, user)
      toast('Jadwal tersimpan.'); setM(null); s.reload()
    } catch (e) { toast(e.message, 'error') } finally { setBusy(false) }
  }

  return (
    <>
      <PageHeader compact title="Penjadwalan pekerjaan" sub="Jadwalkan laporan yang disetujui. Jadwal tidak dapat dihapus dan setiap perubahan tercatat di audit log." />
      <Async state={s}>{list => !list.length ? <Empty text="Belum ada laporan yang disetujui." /> : (
        <div className="space-y-3 lg:space-y-0 lg:divide-y lg:divide-line lg:overflow-hidden lg:rounded-card lg:bg-white lg:shadow-card">
          {list.map(r => (
            <div key={r.id} className="rounded-card bg-white p-4 shadow-card lg:flex lg:items-center lg:justify-between lg:gap-4 lg:rounded-none lg:border-0 lg:shadow-none">
              <div className="min-w-0">
                <div className="flex items-center justify-between gap-3 lg:justify-start"><StatusBadge status={r.status} />{r.schedule && <span className="text-[13px] font-medium text-muted">{fmtDate(r.schedule.date)}</span>}</div>
                <Link to={`/government/reports/${r.id}`} className="mt-2 block text-[15px] font-semibold text-ink hover:text-brand lg:text-sm">{r.title}</Link>
                <p className="mt-1 text-sm text-muted">{r.schedule ? r.schedule.note : 'Belum dijadwalkan'}</p>
              </div>
              <Button variant={r.schedule ? 'outline' : 'primary'} className="mt-3 w-full shrink-0 lg:mt-0 lg:w-auto" onClick={() => open(r)}>{r.schedule ? 'Ubah jadwal' : 'Tetapkan jadwal'}</Button>
            </div>
          ))}
        </div>
      )}</Async>
      <Modal open={!!m} title={m?.schedule ? 'Ubah jadwal' : 'Jadwalkan pekerjaan'} onClose={() => setM(null)}>
        <div className="space-y-3">
          <Field label="Tanggal pengerjaan" type="date" value={date} onChange={e => setDate(e.target.value)} />
          <Field label={m?.schedule ? 'Alasan perubahan' : 'Catatan pekerjaan'} as="textarea" rows={3} value={note} onChange={e => setNote(e.target.value)} />
          <div className="flex justify-end gap-2"><Button variant="outline" onClick={() => setM(null)}>Batal</Button><Button loading={busy} onClick={save}>Simpan jadwal</Button></div>
        </div>
      </Modal>
    </>
  )
}

export function AuditLog() {
  const s = useAsync(() => getAudit(), [])
  return (
    <>
      <PageHeader compact title="Audit log" sub="Riwayat tindakan Pemerintah. Log bersifat permanen dan tidak dapat dihapus." />
      <Async state={s}>{list => !list.length ? <Empty text="Belum ada aktivitas tercatat. Setujui atau jadwalkan laporan untuk melihat log di sini." /> : (<>
        <Card title="Riwayat audit" className="lg:hidden">
          <ul className="space-y-2">{list.map(a => (
            <li key={a.id} className="rounded-ctl bg-subtle p-3 text-sm"><p className="text-[13px] font-semibold text-ink">{a.at} · {a.actor}</p><p className="mt-0.5 text-ink">#{a.reportId} {a.title}</p><p className="mt-0.5 text-muted">{a.action}</p></li>
          ))}</ul>
        </Card>
        <Card className="hidden overflow-x-auto !p-0 lg:block">
          <table className="w-full text-left text-sm">
            <thead className="bg-subtle text-muted"><tr><th className="p-3">Waktu</th><th className="p-3">Petugas</th><th className="p-3">Laporan</th><th className="p-3">Tindakan</th></tr></thead>
            <tbody className="divide-y divide-line">{list.map(a => (
              <tr key={a.id}><td className="whitespace-nowrap p-3">{a.at}</td><td className="p-3">{a.actor}</td><td className="p-3">#{a.reportId} {a.title}</td><td className="p-3">{a.action}</td></tr>
            ))}</tbody>
          </table>
        </Card>
      </>)}</Async>
    </>
  )
}
