import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, FileDown, Pencil, Send, XCircle, BadgeCheck, ImageOff, MapPin, CalendarDays, User, ShieldCheck, AlertTriangle, Sparkles, Loader2, CheckCircle2, Radio } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Button, Card, Field, Modal, SignaturePad, StatusBadge, StatusPipeline, cx, fmtDate, fmtDateTime } from '../components/ui'
import { LocationPreviewMap } from '../components/LocationMap'
import { approveReport, cancelMyReport, downloadReportPdf, forwardReport, getReport, govApprove, rejectReport } from '../services'
import { subscribeReportAi } from '../services/realtime'
import { CANCELLABLE, CRITICALITY_LABEL, EDITABLE, PIPELINE, REASON_LABEL, STATUS_LABEL } from '../constants'

// Lebar layar desktop (lg). Kartu tindakan ditaruh di kolom kanan pada desktop dan tepat di bawah
// isi laporan pada mobile, tanpa dirender dua kali (kanvas tanda tangan menyimpan state sendiri).
function useWide() {
  const q = '(min-width: 1024px)'
  const [wide, setWide] = useState(() => window.matchMedia(q).matches)
  useEffect(() => {
    const mq = window.matchMedia(q)
    const on = () => setWide(mq.matches)
    mq.addEventListener('change', on)
    return () => mq.removeEventListener('change', on)
  }, [])
  return wide
}

const VERDICT_META = {
  pass: { label: 'Lolos ke Admin', badge: 'bg-brand-50 text-on-brand-50', tone: 'text-brand' },
  flag: { label: 'Perlu tinjauan Admin', badge: 'bg-sun-50 text-on-sun-50', tone: 'text-[#B45309] dark:text-[#FCD58A]' },
  fail: { label: 'Perlu perbaikan', badge: 'bg-danger-50 text-on-danger-50', tone: 'text-danger' },
}

const ADMIN_VERDICT_LABEL = {
  pass: ['Lolos', 'font-semibold text-brand'],
  flag: ['Perlu tinjauan', 'font-semibold text-[#B45309] dark:text-[#FCD58A]'],
  fail: ['Tidak lolos', 'font-semibold text-danger'],
}

/**
 * Kartu streaming validasi AI real-time via WebSocket (Laravel Reverb + Claude SSE).
 * Tampil langsung di bawah foto bukti selama laporan berada di tahap `ai_validation`
 * dan tetap mempertahankan hasil streaming setelah selesai agar warga tidak perlu refresh.
 */
function AiLivePanel({ report, stream, wsState, canEdit }) {
  const isValidating = report.status === 'ai_validation'
  const phase = isValidating ? (stream?.phase || 'started') : (stream?.phase || 'completed')
  const isStreaming = isValidating && phase === 'streaming'
  const isDone = !isValidating || phase === 'completed'
  const verdict = stream?.verdict || null
  const criticality = stream?.criticality || report.criticality || null
  const score = stream?.score ?? null
  const reasons = stream?.reasons || []
  const model = stream?.model || null
  const meta = verdict ? VERDICT_META[verdict] : null

  const title = !isDone
    ? 'Pemeriksaan AI secara langsung'
    : verdict === 'fail'
      ? 'Validasi AI: laporan perlu diperbaiki'
      : verdict === 'flag'
        ? 'Validasi AI selesai · perlu tinjauan manual Admin'
        : 'Lolos pemeriksaan AI'

  const statusText = phase === 'thinking'
    ? 'AI sedang menganalisis foto kerusakan, indikasi keaslian gambar, dan kecocokan keterangan...'
    : phase === 'streaming'
      ? 'Menuliskan hasil pemeriksaan AI secara langsung...'
      : 'Menghubungkan ke Claude AI untuk memeriksa foto bukti dan keterangan laporan...'

  const iconCls = !isDone
    ? 'bg-brand-50 text-brand'
    : verdict === 'fail'
      ? 'bg-danger-50 text-on-danger-50'
      : verdict === 'flag'
        ? 'bg-sun-50 text-on-sun-50'
        : 'bg-brand-50 text-brand'

  return (
    <section
      aria-live="polite"
      className={cx(
        'anim-fade rounded-card bg-surface p-4 shadow-card ring-1 sm:p-5 print:hidden',
        !isDone ? 'ring-brand/30' : verdict === 'fail' ? 'ring-danger/35' : verdict === 'flag' ? 'ring-sun/45' : 'ring-brand/25',
      )}
    >
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className={cx('flex h-10 w-10 shrink-0 items-center justify-center rounded-full', iconCls)}>
            {!isDone
              ? <Sparkles size={19} className="animate-pulse" aria-hidden="true" />
              : verdict === 'fail'
                ? <XCircle size={19} aria-hidden="true" />
                : verdict === 'flag'
                  ? <AlertTriangle size={19} aria-hidden="true" />
                  : <CheckCircle2 size={19} aria-hidden="true" />}
          </span>
          <div>
            <h2 className="text-[15px] font-bold text-ink">{title}</h2>
            <p className="text-xs text-muted">
              {model ? `Model ${model}` : 'Validasi otomatis'}
              {!isDone && ' · pembaruan otomatis tanpa refresh'}
            </p>
          </div>
        </div>
        {!isDone ? (
          <span className={cx(
            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold',
            wsState === 'connected' ? 'bg-brand-50 text-on-brand-50' : 'bg-subtle text-muted',
          )}>
            {wsState === 'connected'
              ? <><span className="h-2 w-2 rounded-full bg-brand animate-pulse" aria-hidden="true" />Live</>
              : <><Loader2 size={12} className="animate-spin" aria-hidden="true" />Menghubungkan</>}
          </span>
        ) : (
          <span className="inline-flex items-center gap-1 rounded-full bg-subtle px-2.5 py-1 text-xs font-semibold text-muted">
            <Radio size={12} aria-hidden="true" />Selesai
          </span>
        )}
      </div>

      {(meta || criticality || score != null) && (
        <div className="mt-3.5 flex flex-wrap items-center gap-2">
          {meta && <span className={cx('inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold', meta.badge)}>{meta.label}</span>}
          {criticality && (
            <span className="inline-flex items-center gap-1 rounded-full bg-subtle px-2.5 py-1 text-xs font-semibold text-ink">
              <AlertTriangle size={12} className="text-muted" aria-hidden="true" />
              Urgensi {CRITICALITY_LABEL[criticality] || criticality}
            </span>
          )}
          {score != null && (
            <span className="inline-flex items-center rounded-full bg-subtle px-2.5 py-1 text-xs font-medium tabular-nums text-muted">
              Keyakinan {Math.round(score * 100)}%
            </span>
          )}
        </div>
      )}

      {reasons.length > 0 ? (
        <div className="mt-3.5 rounded-2xl bg-subtle/80 p-3.5">
          <p className="mb-2 text-xs font-semibold text-muted">Catatan pemeriksaan AI</p>
          <ul className="space-y-1.5 text-sm leading-relaxed text-ink">
            {reasons.map((item, idx) => {
              const active = isStreaming && idx === reasons.length - 1
              return (
                <li key={idx} className="flex gap-2">
                  <span className="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-brand" aria-hidden="true" />
                  <span>
                    {item}
                    {active && <span className="ml-1 inline-block h-3.5 w-1.5 animate-pulse rounded-xs bg-brand align-middle" aria-hidden="true" />}
                  </span>
                </li>
              )
            })}
          </ul>
        </div>
      ) : !isDone && (
        <div className="mt-3.5 space-y-2.5 rounded-2xl bg-subtle/80 p-3.5">
          <p className="flex items-center gap-2 text-sm text-muted">
            <Loader2 size={15} className="shrink-0 animate-spin text-brand" aria-hidden="true" />
            <span>{statusText}</span>
          </p>
          <div className="space-y-2" aria-hidden="true">
            <div className="h-2.5 w-4/5 animate-pulse rounded-full bg-line" />
            <div className="h-2.5 w-3/5 animate-pulse rounded-full bg-line" />
          </div>
        </div>
      )}

      {isDone && stream?.auto_corrected && (
        <div className="mt-3.5 rounded-2xl bg-brand-50/80 p-3.5 text-sm text-on-brand-50">
          <p className="font-semibold">Judul, keterangan, atau tagar telah dirapikan otomatis oleh AI sesuai foto dan laporan Anda.</p>
          {stream.correction_summary?.length > 0 && (
            <ul className="mt-1.5 list-disc space-y-1 pl-5 text-xs opacity-90">
              {stream.correction_summary.map((item, idx) => <li key={idx}>{item}</li>)}
            </ul>
          )}
        </div>
      )}

      {isDone && verdict === 'fail' && canEdit && (
        <div className="mt-3.5 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-danger-50 p-3.5 text-sm text-on-danger-50">
          <p className="font-medium">Perbaiki foto atau keterangan sesuai catatan AI di atas lalu kirim ulang.</p>
          <Link to={`/user/reports/${report.id}/edit`}>
            <Button variant="danger"><Pencil size={15} />Perbaiki laporan</Button>
          </Link>
        </div>
      )}
    </section>
  )
}

// Satu halaman detail untuk semua role. Aksi ditampilkan sesuai role & status, dan tiap aksi memanggil
// endpoint-nya sendiri: setujui/tolak/teruskan (Admin) dan pengesahan bertanda tangan (Pemerintah).
// Pelapor bisa mengedit laporan yang ditolak (PBI-8) dan membatalkan sebelum pemerintah menyetujui (PBI-9).
/** Riwayat perubahan jadwal (PBI-22), urut waktu dari yang paling awal. */
export function ScheduleChanges({ changes }) {
  if (!changes?.length) return null
  return (
    <div className="mt-4 border-t border-line pt-3">
      <p className="mb-2 text-[13px] font-semibold text-ink">Riwayat perubahan jadwal</p>
      <ol className="space-y-3">{[...changes].sort((a, b) => (a.at || '').localeCompare(b.at || '')).map((c, i) => (
        <li key={i} className="text-sm">
          <p className="text-ink"><span className="text-muted line-through">{fmtDate(c.oldDate)} s.d. {fmtDate(c.oldEndDate)}</span> menjadi <b className="font-semibold">{fmtDate(c.newDate)} s.d. {fmtDate(c.newEndDate)}</b></p>
          <p className="text-muted">Alasan: {c.reason}</p>
          <p className="text-xs text-muted">{fmtDateTime(c.at)}{c.actor && `, oleh ${c.actor}`}</p>
        </li>
      ))}</ol>
    </div>
  )
}

export default function ReportDetail() {
  const { id } = useParams()
  const { user, toast } = useApp()
  const nav = useNavigate()
  const role = user.role
  const wide = useWide()
  const s = useAsync(() => getReport(id, role), [id])
  const [modal, setModal] = useState(null)
  const [busy, setBusy] = useState(false)
  const [pdfBusy, setPdfBusy] = useState(false)
  const [photo, setPhoto] = useState(0)
  const [cancelReason, setCancelReason] = useState('')
  const [decision, setDecision] = useState({ reason: '', note: '', errors: {} })
  const [sign, setSign] = useState({ name: user.name, title: '', sig: null, errors: {} })
  const [aiStream, setAiStream] = useState(null)
  const [wsState, setWsState] = useState('connecting')
  const notifiedRef = useRef(null)
  const toastRef = useRef(toast)
  toastRef.current = toast

  useEffect(() => {
    setAiStream(null)
    setWsState('connecting')
    notifiedRef.current = null
  }, [id])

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

  const act = async (run, msg) => {
    setBusy(true)
    try { await run(); toast(msg); setModal(null); s.reload() }
    catch (e) { toast(e.message, 'error') } finally { setBusy(false) }
  }
  const pdf = async r => {
    setPdfBusy(true)
    try { await downloadReportPdf(r) } catch (e) { toast(e.message, 'error') } finally { setPdfBusy(false) }
  }
  const reject = () => {
    const errors = {}
    if (!decision.reason) errors.reason = 'Pilih kategori alasan penolakan.'
    if (decision.note.trim().length < 10) errors.note = 'Catatan penolakan minimal 10 karakter.'
    setDecision(d => ({ ...d, errors }))
    if (!Object.keys(errors).length) act(() => rejectReport(id, decision.reason, decision.note.trim()), 'Laporan ditolak.')
  }
  const approveSigned = () => {
    const errors = {}
    if (!sign.name.trim()) errors.name = 'Nama pejabat wajib diisi.'
    if (!sign.title.trim()) errors.title = 'Jabatan wajib diisi.'
    if (!sign.sig) errors.sig = 'Bubuhkan tanda tangan terlebih dahulu.'
    setSign(v => ({ ...v, errors }))
    if (!Object.keys(errors).length) {
      act(() => govApprove(id, { signature: sign.sig, name: sign.name.trim(), title: sign.title.trim() }), 'Laporan disahkan.')
    }
  }

  return (
    <>
      <button onClick={() => nav(-1)} className="mb-4 hidden items-center gap-1.5 text-sm font-semibold text-muted transition hover:text-brand lg:inline-flex print:hidden"><ArrowLeft className="h-4 w-4" />Kembali</button>
      <Async state={s}>{r => {
        const own = r.userId === user.id
        const canEdit = role === 'user' && own && EDITABLE.includes(r.status)
        const canCancel = role === 'user' && own && CANCELLABLE.includes(r.status)
        const canDecide = role === 'admin' && r.status === 'admin_review'
        const canForward = role === 'admin' && r.status === 'approved'
        const canSign = role === 'government' && r.status === 'forwarded'
        const shown = r.photos[Math.min(photo, r.photos.length - 1)]
        const pdfLabel = role === 'admin' ? 'Export PDF' : 'Lihat PDF resmi'
        const showLiveAi = (role === 'admin' || own) && (r.status === 'ai_validation' || aiStream !== null)
        const [adminVerdictText, adminVerdictCls] = ADMIN_VERDICT_LABEL[r.aiValidation?.verdict] || [r.aiValidation?.verdict, 'font-semibold text-ink']

        const actions = <>
          {role === 'admin' && r.aiValidation && (
            <Card title="Hasil validasi AI" className="print:hidden">
              <div className="space-y-2 text-sm">
                <p className="flex items-center justify-between gap-3"><span className="text-muted">Hasil</span><span className={adminVerdictCls}>{adminVerdictText}</span></p>
                <p className="flex items-center justify-between gap-3"><span className="text-muted">Tingkat urgensi</span><span className="font-semibold text-ink">{r.aiValidation.criticality ? CRITICALITY_LABEL[r.aiValidation.criticality] : 'Belum dinilai'}</span></p>
                {r.aiValidation.score != null && <p className="flex items-center justify-between gap-3"><span className="text-muted">Skor</span><span className="font-semibold tabular-nums text-ink">{r.aiValidation.score}</span></p>}
                {r.aiValidation.reasons.length > 0 && <ul className="list-disc space-y-1 pl-5 text-ink">{r.aiValidation.reasons.map((x, i) => <li key={i}>{x}</li>)}</ul>}
                <p className="text-xs text-muted">{r.aiValidation.model}{r.aiValidation.at && `, ${fmtDateTime(r.aiValidation.at)}`}</p>
              </div>
            </Card>
          )}
          {canDecide && (
            <Card title="Keputusan Admin" className="print:hidden">
              <div className="space-y-3">
                <Field as="select" label="Kategori alasan (wajib jika menolak)" value={decision.reason} error={decision.errors.reason} onChange={e => setDecision(d => ({ ...d, reason: e.target.value }))}>
                  <option value="">Pilih kategori alasan</option>
                  {Object.entries(REASON_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </Field>
                <Field as="textarea" rows={3} label="Catatan keputusan" placeholder="Minimal 10 karakter jika menolak" value={decision.note} error={decision.errors.note} onChange={e => setDecision(d => ({ ...d, note: e.target.value }))} />
                <div className="grid grid-cols-2 gap-3">
                  <Button variant="danger-outline" disabled={busy} onClick={reject}><XCircle size={16} />Tolak</Button>
                  <Button loading={busy} onClick={() => act(() => approveReport(id, decision.note.trim()), 'Laporan disetujui.')}><ShieldCheck size={16} />Setujui</Button>
                </div>
              </div>
            </Card>
          )}
          {canSign && (
            <Card title="Tanda tangan digital pejabat" className="print:hidden">
              <div className="space-y-3">
                <Field label="Nama pejabat" autoComplete="name" maxLength={100} value={sign.name} error={sign.errors.name} onChange={e => setSign(v => ({ ...v, name: e.target.value }))} />
                <Field label="Jabatan" placeholder="Contoh: Kepala Bidang Jalan dan Jembatan" maxLength={100} value={sign.title} error={sign.errors.title} onChange={e => setSign(v => ({ ...v, title: e.target.value }))} />
                <div>
                  <SignaturePad onChange={sig => setSign(v => ({ ...v, sig }))} />
                  {sign.errors.sig && <p className="mt-1.5 text-xs font-medium text-danger">{sign.errors.sig}</p>}
                </div>
                <Button className="w-full" loading={busy} onClick={approveSigned}><BadgeCheck size={16} />Setujui dan sahkan</Button>
              </div>
            </Card>
          )}
          {(canEdit || canCancel || canForward) && (
            <Card title="Tindakan" className="print:hidden"><div className="flex flex-col gap-2">
              {canEdit && <Link to={`/user/reports/${r.id}/edit`} className="block"><Button className="w-full"><Pencil size={16} />Perbaiki laporan</Button></Link>}
              {canCancel && <Button variant="danger-outline" className="w-full" onClick={() => setModal('cancel')}><XCircle size={16} />Batalkan laporan</Button>}
              {canForward && <Button className="w-full" onClick={() => setModal('send')}><Send size={16} />Teruskan ke Pemerintah</Button>}
            </div></Card>
          )}
        </>

        return (
          <div className="space-y-4 lg:space-y-5">
            <header className="flex flex-wrap items-start justify-between gap-4">
              <div className="min-w-0 flex-1">
                <div className="flex items-center justify-between gap-3">
                  <p className="font-mono text-xs text-muted">{r.code || `#${r.id}`}{r.criticality && ` · Urgensi ${CRITICALITY_LABEL[r.criticality] || r.criticality}`}</p>
                  <span className="lg:hidden"><StatusBadge status={r.status} /></span>
                </div>
                <h1 className="mt-1.5 text-[22px] font-bold leading-snug tracking-tight text-ink sm:text-[28px]">{r.title}</h1>
                <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1.5 text-[13px] text-muted">
                  {r.location && <span className="inline-flex items-center gap-1.5"><MapPin size={14} />{r.location}</span>}
                  <span className="inline-flex items-center gap-1.5"><CalendarDays size={14} />{fmtDate(r.date)}</span>
                  {r.author && <span className="inline-flex items-center gap-1.5"><User size={14} />Pelapor: {r.author}</span>}
                  {r.criticality && <span className="hidden items-center gap-1.5 lg:inline-flex"><AlertTriangle size={14} />Tingkat kritis: {CRITICALITY_LABEL[r.criticality] || r.criticality}</span>}
                </p>
              </div>
              <div className="hidden lg:block print:hidden"><Button variant="outline" loading={pdfBusy} onClick={() => pdf(r)}><FileDown size={16} />{pdfLabel}</Button></div>
            </header>
            <div className="grid gap-4 lg:grid-cols-[1fr_340px] lg:gap-5">
              <div className="space-y-4 lg:space-y-5">
                <Card>
                  {shown ? (
                    <div className="mb-4">
                      <img src={shown.url} alt="Foto bukti" className="max-h-96 w-full rounded-ctl bg-subtle object-contain" />
                      {r.photos.length > 1 && <div className="mt-2 flex gap-2 overflow-x-auto print:hidden">{r.photos.map((p, i) => (
                        <button key={p.id} onClick={() => setPhoto(i)} aria-label={`Lihat foto ${i + 1}`} aria-pressed={i === photo} className={`h-16 w-16 shrink-0 overflow-hidden rounded-ctl border-2 ${i === photo ? 'border-brand' : 'border-transparent opacity-70 hover:opacity-100'}`}><img src={p.url} alt="" className="h-full w-full object-cover" /></button>
                      ))}</div>}
                    </div>
                  ) : <div className="mb-4 flex h-32 items-center justify-center gap-2 rounded-ctl bg-subtle text-[13px] text-muted"><ImageOff size={16} />Tidak ada foto bukti</div>}
                  <h2 className="mb-1.5 text-[15px] font-semibold text-ink">Deskripsi</h2>
                  <p className="whitespace-pre-line text-sm leading-relaxed text-muted">{r.description}</p>
                  {r.tags.length > 0 && <ul className="mt-4 flex flex-wrap gap-2" aria-label="Tag">{r.tags.map(t => <li key={t} className="rounded-full bg-subtle px-3 py-1 text-[13px] font-medium text-ink">#{t}</li>)}</ul>}
                </Card>
                {r.latitude != null && r.longitude != null && (
                  <Card title="Lokasi kejadian">
                    <LocationPreviewMap latitude={r.latitude} longitude={r.longitude} location={r.location} height="h-52" />
                  </Card>
                )}
                {showLiveAi && <AiLivePanel report={r} stream={aiStream} wsState={wsState} canEdit={canEdit} />}
                {!wide && actions}
                {r.schedule && <Card title="Jadwal perbaikan"><p className="text-sm font-semibold text-brand">{fmtDate(r.schedule.date)}{r.schedule.endDate && ` s.d. ${fmtDate(r.schedule.endDate)}`}</p>{r.schedule.executor && <p className="mt-1 text-sm text-ink">Pelaksana: {r.schedule.executor}</p>}{r.schedule.note && <p className="mt-1 text-sm text-muted">{r.schedule.note}</p>}<ScheduleChanges changes={r.schedule.changes} /></Card>}
                {r.signature && <Card title="Tanda tangan digital Pemerintah"><img src={r.signature} alt="Tanda tangan" className="h-20" />{r.signer && <p className="mt-2 text-sm text-muted"><b className="font-semibold text-ink">{r.signer.name}</b>, {r.signer.title}</p>}</Card>}
                <Card title="Catatan proses">
                  {!r.history.length ? <p className="text-sm text-muted">Belum ada catatan.</p> : (
                    <ol className="space-y-4">{[...r.history].reverse().map((h, i) => (
                      <li key={i} className="flex gap-3 text-sm"><span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand" />
                        <div>
                          <p className="font-semibold text-ink">{STATUS_LABEL[h.status] || h.status}</p>
                          {h.reason && <p className="text-danger">Alasan: {REASON_LABEL[h.reason] || h.reason}</p>}
                          <p className="text-muted">{h.note || (h.from ? `Status berubah dari ${STATUS_LABEL[h.from] || h.from}.` : 'Laporan dibuat.')}</p>
                          <p className="mt-0.5 text-xs text-muted/80">{fmtDateTime(h.at)}{h.actor && `, oleh ${h.actor}`}</p>
                        </div>
                      </li>
                    ))}</ol>
                  )}
                </Card>
              </div>
              {/* Tidak sticky bila ada formulir keputusan/tanda tangan: kolom bisa lebih tinggi dari layar dan tombolnya tak terjangkau. */}
              <aside className={`space-y-4 lg:space-y-5 lg:self-start ${canDecide || canSign ? '' : 'lg:sticky lg:top-24'}`}>
                <Card title="Linimasa status">
                  <div className="mb-4 hidden lg:block"><StatusBadge status={r.status} /></div>
                  {PIPELINE.includes(r.status) ? <StatusPipeline report={r} /> : <p className="text-sm text-muted">Laporan berstatus {STATUS_LABEL[r.status] || r.status} dan tidak melanjutkan alur penanganan.</p>}
                </Card>
                {wide && actions}
              </aside>
            </div>
            <Button className="w-full lg:hidden print:hidden" variant={canDecide || canSign || canForward ? 'outline' : 'primary'} loading={pdfBusy} onClick={() => pdf(r)}><FileDown size={16} />{pdfLabel}</Button>

            <Modal open={modal === 'cancel'} title="Batalkan laporan?" onClose={() => setModal(null)}>
              <p className="mb-3 text-sm text-muted">Laporan akan ditandai Dibatalkan dan tidak diproses lebih lanjut. Pembatalan tidak bisa diurungkan.</p>
              <Field as="textarea" rows={3} maxLength={500} label="Alasan (opsional)" value={cancelReason} onChange={e => setCancelReason(e.target.value)} />
              <div className="mt-4 flex justify-end gap-2"><Button variant="outline" onClick={() => setModal(null)}>Kembali</Button><Button variant="danger" loading={busy} onClick={() => act(() => cancelMyReport(id, cancelReason.trim()), 'Laporan dibatalkan.')}>Ya, batalkan</Button></div>
            </Modal>
            <Modal open={modal === 'send'} title="Teruskan ke Pemerintah?" onClose={() => setModal(null)}>
              <p className="mb-4 text-sm text-muted">Laporan ditandai Diteruskan dan muncul di dashboard Pemerintah.</p>
              <div className="flex justify-end gap-2"><Button variant="outline" onClick={() => setModal(null)}>Kembali</Button><Button loading={busy} onClick={() => act(() => forwardReport(id), 'Laporan terkirim ke Pemerintah.')}>Teruskan</Button></div>
            </Modal>
          </div>
        )
      }}</Async>
    </>
  )
}
