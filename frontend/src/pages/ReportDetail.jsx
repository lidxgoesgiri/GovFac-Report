import { useEffect, useRef, useState } from 'react'
import { Link, useOutletContext, useParams } from 'react-router-dom'
import { ArrowRight, FileDown, Pencil, PencilLine, Send, XCircle } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, BottomBar, Button, Field, Modal, cx, useWide } from '../components/ui'
import AiLivePanel from '../components/AiLivePanel'
import { AiResult, RejectForm } from '../components/ReviewPanel'
import { PANEL_HEAD, ReportContent, ReportHeading, ReportJourney, ScheduleInfo, StageNow, StoppedInfo } from '../components/ReportParts'
import { approveReport, cancelMyReport, downloadReportPdf, forwardReport, getReport, rejectReport } from '../services'
import { subscribeReportAi } from '../services/realtime'
import { CANCELLABLE, EDITABLE, PIPELINE } from '../constants'

// Keputusan Admin: kartu di kolom kanan pada desktop, bilah di bawah layar pada HP.
function Decision({ report: r, wide, onDone, onStale }) {
  const { toast } = useApp()
  const [note, setNote] = useState('')
  const [noting, setNoting] = useState(false)
  const [rejecting, setRejecting] = useState(false)
  const [busy, setBusy] = useState(false)

  const act = async (run, step) => {
    setBusy(true)
    try { await run(); setRejecting(false); onDone(step) } catch (e) {
      toast(e.message, 'error')
      // 409: sudah diputuskan Admin lain atau dibatalkan pelapor.
      if (e.status === 409) { setRejecting(false); onStale() }
    } finally { setBusy(false) }
  }
  const rejectForm = <RejectForm busy={busy} onSubmit={(reason, text) => act(() => rejectReport(r.id, reason, text), 'rejected')} onCancel={() => setRejecting(false)} />

  if (r.status === 'approved') {
    const body = <>
      <div><p className="text-[17px] font-extrabold lg:text-xl">Laporan disetujui</p><p className="mt-1 text-sm leading-relaxed">Teruskan sekarang supaya Pemerintah bisa menjadwalkan perbaikannya.</p></div>
      <Button className="min-h-12 w-full text-[15px]" loading={busy} onClick={() => act(() => forwardReport(r.id), 'forwarded')}><Send size={16} />Teruskan ke Pemerintah</Button>
    </>
    return wide ? <section role="status" className="space-y-4 rounded-card bg-brand-50 p-5 text-on-brand-50 print:hidden">{body}</section> : <BottomBar role="status" tone="bg-brand-50 text-on-brand-50" className="space-y-3">{body}</BottomBar>
  }
  if (rejecting && wide) return <section className="rounded-card bg-surface p-5 shadow-card print:hidden"><h2 className={cx(PANEL_HEAD, 'mb-1.5')}>Mengapa laporan ini ditolak?</h2>{rejectForm}</section>

  const buttons = <>
    {noting && <Field as="textarea" rows={wide ? 3 : 2} maxLength={1000} label="Catatan saat menyetujui" placeholder="Contoh: foto dan lokasi sudah sesuai." value={note} onChange={e => setNote(e.target.value)} />}
    <div className="grid grid-cols-2 gap-2.5">
      <Button variant="danger-outline" className="min-h-12 text-[15px]" disabled={busy} onClick={() => setRejecting(true)}>Tolak</Button>
      <Button className="min-h-12 text-[15px]" loading={busy && !rejecting} onClick={() => act(() => approveReport(r.id, note.trim()), 'approved')}>Setujui</Button>
    </div>
    {!noting && <button type="button" onClick={() => setNoting(true)} className="inline-flex min-h-11 items-center gap-2 text-sm font-bold text-brand hover:underline max-lg:-my-1.5 max-lg:w-full max-lg:justify-center lg:-mb-2"><PencilLine size={16} aria-hidden="true" />Tambah catatan</button>}
  </>
  return wide
    ? <section aria-labelledby="decide" className="space-y-4 rounded-card bg-surface p-5 shadow-card print:hidden"><h2 id="decide" className={PANEL_HEAD}>Apa keputusan Anda?</h2>{buttons}</section>
    : <><BottomBar className="space-y-3">{buttons}</BottomBar><Modal open={rejecting} title="Mengapa laporan ini ditolak?" onClose={() => !busy && setRejecting(false)}>{rejectForm}</Modal></>
}

// Setelah Admin menolak atau meneruskan, tawarkan laporan berikutnya di antrean.
function Decided({ step, wide }) {
  const body = <>
    <p className="text-[17px] font-extrabold lg:text-xl">{step === 'rejected' ? 'Laporan ditolak' : 'Laporan terkirim ke Pemerintah'}</p>
    <Link to="/admin/reports" className="block"><Button className="min-h-12 w-full text-[15px]">Laporan berikutnya<ArrowRight size={17} /></Button></Link>
  </>
  return wide ? <section role="status" className="space-y-3.5 rounded-card bg-surface p-5 text-ink shadow-card print:hidden">{body}</section> : <BottomBar role="status" className="space-y-3 text-ink">{body}</BottomBar>
}

// Halaman detail untuk warga dan Admin (Pemerintah punya GovReport.jsx).
// Pelapor bisa mengedit laporan yang ditolak (PBI-8) dan membatalkan sebelum pemerintah menyetujui (PBI-9).
function Detail({ id }) {
  const { user, toast } = useApp()
  const { refreshPending } = useOutletContext()
  const role = user.role
  const wide = useWide()
  const s = useAsync(() => getReport(id, role), [id])
  const [cancelling, setCancelling] = useState(false)
  const [busy, setBusy] = useState(false)
  const [pdfBusy, setPdfBusy] = useState(false)
  const [cancelReason, setCancelReason] = useState('')
  // Keputusan yang baru diambil di halaman ini.
  const [decided, setDecided] = useState('')
  const [aiStream, setAiStream] = useState(null)
  const [wsState, setWsState] = useState('connecting')
  const notifiedRef = useRef(null)
  const toastRef = useRef(toast)
  toastRef.current = toast

  useEffect(() => { window.scrollTo(0, 0) }, [])

  const report = s.data
  const canWatchAi = !!report && (role === 'admin' || report.userId === user.id)
  const isAiValidating = report?.status === 'ai_validation'

  useEffect(() => {
    if (!canWatchAi || !isAiValidating) return undefined

    return subscribeReportAi(id, {
      onStateChange: setWsState,
      onSubscribed: () => {
        // Mengatasi race condition bila validasi selesai tepat di jeda antara GET awal dan subscribe WebSocket.
        s.reload(true)
      },
      onEvent: payload => {
        if (!payload || String(payload.report_id) !== String(id)) return

        setAiStream(prev => ({
          ...(prev || {}),
          ...payload,
          reasons: payload.reasons?.length ? payload.reasons : (prev?.reasons || []),
          verdict: payload.verdict ?? prev?.verdict ?? null,
          criticality: payload.criticality ?? prev?.criticality ?? null,
          score: payload.score ?? prev?.score ?? null,
          model: payload.model ?? prev?.model ?? null,
        }))

        if (payload.phase === 'completed') {
          s.mutate(curr => {
            if (!curr) return curr
            return {
              ...curr,
              title: payload.title ?? curr.title,
              description: payload.description ?? curr.description,
              tags: Array.isArray(payload.tags) && payload.tags.length ? payload.tags : curr.tags,
              status: payload.status || curr.status,
              criticality: payload.criticality ?? curr.criticality,
              aiValidation: role === 'admin'
                ? {
                    verdict: payload.verdict,
                    score: payload.score,
                    criticality: payload.criticality,
                    reasons: payload.reasons || [],
                    model: payload.model,
                    at: payload.validated_at,
                  }
                : curr.aiValidation,
            }
          })

          const key = `${payload.report_id}:${payload.revision}`
          if (notifiedRef.current !== key) {
            notifiedRef.current = key
            toastRef.current(
              payload.verdict === 'fail'
                ? 'Validasi AI selesai: laporan perlu diperbaiki.'
                : payload.auto_corrected
                  ? 'Validasi AI selesai & teks/tagar dirapikan otomatis.'
                  : 'Validasi AI selesai: laporan masuk antrean Ditinjau Admin.',
              payload.verdict === 'fail' ? 'error' : 'success',
            )
          }

          s.reload(true)
        }
      },
    })
  }, [canWatchAi, isAiValidating, id, role, s.reload, s.mutate])

  // Fallback otomatis hanya bila WebSocket sedang tidak tersambung saat status masih `ai_validation`.
  useEffect(() => {
    if (!canWatchAi || !isAiValidating || wsState === 'connected') return undefined
    const timer = setInterval(() => s.reload(true), 4000)
    return () => clearInterval(timer)
  }, [canWatchAi, isAiValidating, wsState, s.reload])

  const pdf = async r => {
    setPdfBusy(true)
    try { await downloadReportPdf(r) } catch (e) { toast(e.message, 'error') } finally { setPdfBusy(false) }
  }
  const cancel = async () => {
    setBusy(true)
    try { await cancelMyReport(id, cancelReason.trim()); toast('Laporan dibatalkan.'); setCancelling(false); s.reload(true) }
    catch (e) { toast(e.message, 'error') } finally { setBusy(false) }
  }

  return (
    <Async state={s}>{r => {
      const own = r.userId === user.id
      const isAdmin = role === 'admin'
      const canEdit = role === 'user' && own && EDITABLE.includes(r.status)
      const canCancel = role === 'user' && own && CANCELLABLE.includes(r.status)
      const canDecide = isAdmin && (r.status === 'admin_review' || r.status === 'approved')
      const finished = isAdmin && (decided === 'rejected' || decided === 'forwarded')
      const showLiveAi = (isAdmin || own) && (r.status === 'ai_validation' || aiStream !== null)
      const editButton = <Link to={`/user/reports/${r.id}/edit`} className="block"><Button className="min-h-12 w-full text-[15px]"><Pencil size={16} />Perbaiki laporan</Button></Link>
      // Hasil streaming sudah memuat catatan penolakannya, jadi kartu penolakan baru dipakai saat halaman dibuka lagi.
      const status = showLiveAi ? <AiLivePanel report={r} stream={aiStream} wsState={wsState} canEdit={canEdit && wide} />
        : !PIPELINE.includes(r.status) ? <StoppedInfo report={r}>{canEdit && wide && <div className="mt-4">{editButton}</div>}</StoppedInfo>
          : r.status === 'scheduled' && r.schedule ? <ScheduleInfo schedule={r.schedule} />
            : !wide && !canDecide && <StageNow report={r} />
      const hasBar = !wide && (canDecide || finished || canEdit)
      const pdfButton = cls => <Button variant="outline" className={cx('print:hidden', cls)} loading={pdfBusy} onClick={() => pdf(r)}><FileDown size={16} />Unduh PDF</Button>
      const [backTo, backLabel] = !isAdmin ? ['/user/reports', 'Laporan saya']
        : canDecide || finished || r.status === 'ai_validation' ? ['/admin/reports', 'Laporan masuk'] : ['/admin/history', 'Riwayat keputusan']

      return (
        <div className={cx('space-y-4 lg:space-y-5', hasBar && 'pb-28')}>
          <ReportHeading report={r} backTo={backTo} backLabel={backLabel} action={pdfButton('max-lg:hidden')} />
          <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start xl:grid-cols-[minmax(0,1fr)_380px]">
            <div className="min-w-0 space-y-4">{!wide && status}<ReportContent report={r} /></div>
            <div className="min-w-0 space-y-4">
              {finished ? <Decided step={decided} wide={wide} /> : canDecide && <Decision report={r} wide={wide} onDone={step => { setDecided(step); refreshPending(); s.reload(true) }} onStale={() => { refreshPending(); s.reload(true) }} />}
              {wide && status}
              {isAdmin && !showLiveAi && r.aiValidation && <AiResult result={r.aiValidation} className="rounded-card bg-surface shadow-card sm:p-5" />}
              <ReportJourney report={r} waiting={isAdmin && r.status === 'admin_review' ? 'Menunggu keputusan Anda' : undefined} />
            </div>
          </div>
          {pdfButton('w-full lg:hidden')}
          {canCancel && <div className="flex justify-center lg:justify-end print:hidden"><button type="button" onClick={() => setCancelling(true)} className="inline-flex min-h-11 items-center gap-2 rounded-full px-4 text-sm font-bold text-danger hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"><XCircle size={16} aria-hidden="true" />Batalkan laporan</button></div>}
          {canEdit && !wide && <BottomBar>{editButton}</BottomBar>}

          <Modal open={cancelling} title="Batalkan laporan?" onClose={() => setCancelling(false)}>
            <p className="mb-3 text-sm text-muted">Laporan akan ditandai Dibatalkan dan tidak diproses lebih lanjut. Pembatalan tidak bisa diurungkan.</p>
            <Field as="textarea" rows={3} maxLength={500} label="Alasan (opsional)" value={cancelReason} onChange={e => setCancelReason(e.target.value)} />
            <div className="mt-4 flex justify-end gap-2"><Button variant="outline" onClick={() => setCancelling(false)}>Kembali</Button><Button variant="danger" loading={busy} onClick={cancel}>Ya, batalkan</Button></div>
          </Modal>
        </div>
      )
    }}</Async>
  )
}

export default function ReportDetail() {
  const { id } = useParams()
  // key: laporan lain yang dibuka dari notifikasi tidak membawa hasil streaming atau keputusan laporan sebelumnya.
  return <Detail key={id} id={id} />
}
