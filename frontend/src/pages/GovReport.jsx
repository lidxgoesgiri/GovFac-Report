import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { ArrowRight, BadgeCheck, CalendarCheck, CalendarPlus, CircleCheck, FileDown } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Button, Field, Modal, SignaturePad, cx, fmtDate, useWide } from '../components/ui'
import { ReportContent, ReportHeading, ReportJourney, ScheduleChanges } from '../components/ReportParts'
import ScheduleForm from '../components/ScheduleForm'
import { downloadReportPdf, getGovQueue, getReport, govApprove } from '../services'

const HEAD = 'text-xl font-extrabold leading-snug tracking-tight text-ink'
const BAR = 'fixed inset-x-0 bottom-0 z-40 rounded-t-sheet px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-4 shadow-[0_-8px_24px_rgb(18_26_22/.06)] print:hidden'

// Nama dan jabatan diambil dari akun; isiannya baru dibuka bila perlu diubah atau jabatannya belum ada di akun.
function SignForm({ report, onSigned, onStale }) {
  const { user, toast } = useApp()
  const nav = useNavigate()
  const [f, setF] = useState({ name: user.name || '', title: user.position || '', signature: null })
  const [editing, setEditing] = useState(!user.name || !user.position)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = k => e => setF(v => ({ ...v, [k]: e.target.value }))

  const submit = async ev => {
    ev.preventDefault()
    const e = {}
    if (!f.name.trim()) e.name = 'Nama pejabat wajib diisi.'
    if (!f.title.trim()) e.title = 'Jabatan wajib diisi.'
    if (!f.signature) e.signature = 'Bubuhkan tanda tangan terlebih dahulu.'
    setErrors(e)
    if (e.name || e.title) setEditing(true)
    if (Object.keys(e).length) return
    setBusy(true)
    try {
      await govApprove(report.id, { signature: f.signature, name: f.name.trim(), title: f.title.trim() })
      onSigned()
    } catch (err) {
      // 404: laporan yang dibatalkan pelapor tidak lagi terlihat oleh Pemerintah.
      if (err.status === 404) {
        toast('Laporan ini sudah dibatalkan pelapor.', 'error')
        nav('/government/dashboard', { replace: true })
        return
      }
      toast(err.message, 'error')
      setBusy(false)
      // 409: sudah disahkan pejabat lain, jadi tampilkan keadaan terbarunya.
      if (err.status === 409) onStale()
      else if (err.fields?.signer_name || err.fields?.signer_title) { setErrors({ name: err.fields.signer_name, title: err.fields.signer_title }); setEditing(true) }
    }
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-3.5">
      {editing ? (
        <div className="space-y-3">
          <Field label="Nama pejabat" autoComplete="name" maxLength={100} value={f.name} error={errors.name} onChange={set('name')} />
          <Field label="Jabatan" placeholder="Contoh: Kepala Bidang Jalan dan Jembatan" maxLength={100} value={f.title} error={errors.title} onChange={set('title')} />
        </div>
      ) : (
        <div className="flex items-center justify-between gap-3 rounded-2xl bg-subtle py-2.5 pl-3.5 pr-1.5">
          <div className="min-w-0"><p className="text-[15px] font-bold text-ink">{f.name}</p><p className="text-[13px] text-muted">{[f.title, user.agency].filter(Boolean).join(', ')}</p></div>
          <button type="button" onClick={() => setEditing(true)} className="min-h-11 shrink-0 rounded-full px-3 text-sm font-bold text-brand hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">Ubah</button>
        </div>
      )}
      <div>
        <SignaturePad onChange={signature => { setF(v => ({ ...v, signature })); setErrors(v => ({ ...v, signature: undefined })) }} />
        {errors.signature && <p role="alert" className="mt-1.5 text-xs font-medium text-danger">{errors.signature}</p>}
      </div>
      <Button type="submit" className="min-h-12 w-full text-[15px]" loading={busy}><BadgeCheck size={17} />Sahkan laporan</Button>
    </form>
  )
}

function NextReport({ id }) {
  const nav = useNavigate()
  const { toast } = useApp()
  const [busy, setBusy] = useState(false)
  const go = async () => {
    setBusy(true)
    try {
      const next = (await getGovQueue({ perPage: 2 })).items.find(r => String(r.id) !== String(id))
      if (!next) toast('Tidak ada lagi laporan yang menunggu pengesahan.')
      nav(next ? `/government/reports/${next.id}` : '/government/dashboard')
    } catch (e) { toast(e.message, 'error'); setBusy(false) }
  }
  return <Button className="min-h-12 w-full text-[15px]" loading={busy} onClick={go}>Laporan berikutnya<ArrowRight size={17} /></Button>
}

function ScheduleInfo({ schedule: s, children }) {
  return (
    <section aria-labelledby="schedule-dates" className="rounded-card bg-brand-50 p-4 text-on-brand-50 sm:p-5">
      <p className="flex items-center gap-2 text-sm font-bold"><CalendarCheck size={18} aria-hidden="true" />Perbaikan sudah dijadwalkan</p>
      <h2 id="schedule-dates" className="mt-2 text-[22px] font-extrabold leading-snug tracking-tight sm:text-2xl">{fmtDate(s.date)}{s.endDate && ` sampai ${fmtDate(s.endDate)}`}</h2>
      {s.executor && <p className="mt-1.5 text-sm">Dikerjakan {s.executor}.</p>}
      {s.note && <p className="mt-1.5 whitespace-pre-line text-sm">{s.note}</p>}
      {s.changes?.length > 0 && <div className="mt-4 rounded-2xl bg-surface px-4 pb-4 [&>div]:mt-0 [&>div]:border-0"><ScheduleChanges changes={s.changes} /></div>}
      {children}
    </section>
  )
}

// Pemerintah: sahkan dengan tanda tangan, lalu tetapkan jadwal di tempat yang sama.
function Detail({ id }) {
  const { toast } = useApp()
  const wide = useWide()
  const s = useAsync(() => getReport(id, 'government'), [id])
  // Yang baru saja dikerjakan di halaman ini: 'signed', 'later' (jadwal ditunda), atau 'scheduled'.
  const [just, setJust] = useState('')
  const [sheet, setSheet] = useState(false)
  const [pdfBusy, setPdfBusy] = useState(false)
  useEffect(() => { window.scrollTo(0, 0) }, [])

  const advance = step => { setJust(step); if (step !== 'signed') setSheet(false); s.reload(true) }
  const pdf = async r => {
    setPdfBusy(true)
    try { await downloadReportPdf(r) } catch (e) { toast(e.message, 'error') } finally { setPdfBusy(false) }
  }

  return (
    <Async state={s}>{r => {
      const canSign = r.status === 'forwarded'
      const canSchedule = r.status === 'gov_approved' && just !== 'later'
      const form = canSign
        ? <SignForm report={r} onSigned={() => advance('signed')} onStale={() => { setSheet(false); s.reload() }} />
        : canSchedule && <ScheduleForm report={r} onSaved={() => advance('scheduled')} onCancel={just === 'signed' ? () => advance('later') : undefined} cancelLabel="Nanti saja" />
      const title = canSign ? 'Sahkan laporan ini' : 'Kapan perbaikannya dikerjakan?'
      const signedLine = <p className="flex items-center gap-2 text-sm font-bold text-on-brand-50"><CircleCheck size={18} aria-hidden="true" />Laporan disahkan</p>
      const info = r.status === 'scheduled' && r.schedule && (
        <ScheduleInfo schedule={r.schedule}>{wide && just === 'scheduled' && <div role="status" className="mt-4 space-y-3"><p className="text-sm">Jadwal tersimpan dan pelapor menerima notifikasi.</p><NextReport id={id} /></div>}</ScheduleInfo>
      )
      const pdfButton = cls => <Button variant="outline" className={cx('print:hidden', cls)} loading={pdfBusy} onClick={() => pdf(r)}><FileDown size={16} />Unduh PDF</Button>

      return (
        <div className={cx('space-y-4 lg:space-y-5', !wide && (form || just) && 'pb-28')}>
          <ReportHeading report={r} backTo={canSign ? '/government/verified-reports' : '/government/schedules'} backLabel={canSign ? 'Laporan terverifikasi' : 'Penjadwalan'} action={pdfButton('max-lg:hidden')} />
          <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px] xl:grid-cols-[minmax(0,1fr)_380px] lg:items-start">
            <div className="min-w-0 space-y-4">{!wide && info}<ReportContent report={r} /></div>
            <div className="min-w-0 space-y-4">
              {wide && info}
              {wide && canSign && (
                <section aria-labelledby="sign" className="rounded-card bg-surface p-5 shadow-card print:hidden">
                  <h2 id="sign" className={HEAD}>{title}</h2>
                  <p className="mb-4 mt-1.5 text-sm leading-relaxed text-muted">Setelah Anda tanda tangani, laporan resmi masuk rencana perbaikan.</p>
                  {form}
                </section>
              )}
              {wide && canSchedule && <section aria-labelledby="schedule" className="space-y-2.5 rounded-card bg-brand-50 p-5 print:hidden">{signedLine}<h2 id="schedule" className={HEAD}>{title}</h2>{form}</section>}
              {wide && r.status === 'gov_approved' && just === 'later' && <section role="status" className="space-y-3 rounded-card bg-brand-50 p-5 text-on-brand-50">{signedLine}<p className="text-sm leading-relaxed">Jadwalnya bisa diisi nanti. Laporan ini menunggu di Dashboard, bagian Perlu dijadwalkan.</p><NextReport id={id} /></section>}
              <ReportJourney report={r} waiting={canSign ? 'Menunggu pengesahan Anda' : undefined} />
            </div>
          </div>
          {pdfButton('w-full lg:hidden')}

          {!wide && form && <div data-decision-bar className={cx(BAR, 'bg-surface')}><Button className="min-h-12 w-full text-[15px]" onClick={() => setSheet(true)}>{canSign ? <><BadgeCheck size={17} />Sahkan laporan</> : <><CalendarPlus size={17} />Tetapkan jadwal</>}</Button></div>}
          {!wide && !form && just && (
            <div data-decision-bar role="status" className={cx(BAR, 'space-y-3 bg-brand-50 text-on-brand-50')}>
              <div><p className="text-[17px] font-extrabold">{just === 'scheduled' ? 'Jadwal tersimpan' : 'Laporan disahkan'}</p><p className="mt-0.5 text-sm">{just === 'scheduled' ? 'Pelapor menerima notifikasi.' : 'Jadwalnya bisa diisi nanti dari Dashboard.'}</p></div>
              <NextReport id={id} />
            </div>
          )}
          <Modal open={!wide && sheet && !!form} title={title} onClose={() => setSheet(false)}>{canSchedule && just === 'signed' && <div className="-mt-2 mb-3">{signedLine}</div>}{form}</Modal>
        </div>
      )
    }}</Async>
  )
}

export default function GovReport() {
  const { id } = useParams()
  // key: laporan berikutnya selalu dibuka dengan isian kosong dan dari atas halaman.
  return <Detail key={id} id={id} />
}
