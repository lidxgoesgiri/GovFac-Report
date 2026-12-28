import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowLeft, ImageOff, MapPin, Maximize2, Send, Sparkles, ThumbsUp, User } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Button, Field, Modal, Urgency, chipCls, cx, fmtDate, useWide } from './ui'
import { approveReport, forwardReport, getReport, rejectReport } from '../services'
import { REASON_LABEL, STATUS_LABEL } from '../constants'

const AI_TITLE = { pass: 'Lolos pemeriksaan AI', flag: 'AI meminta Anda memeriksa', fail: 'Tidak lolos pemeriksaan AI' }
// Bilah keputusan: menempel di bawah layar HP (menutup tab navigasi), dan di dasar kartu pada desktop.
const BAR = 'fixed inset-x-0 bottom-0 z-40 rounded-t-sheet px-4 pb-[calc(1rem+env(safe-area-inset-bottom))] pt-4 shadow-[0_-8px_24px_rgb(18_26_22/.06)] lg:sticky lg:z-10 lg:rounded-none lg:px-6 lg:py-4 lg:shadow-none'

function RejectForm({ busy, onSubmit, onCancel }) {
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const [errors, setErrors] = useState({})
  const submit = e => {
    e.preventDefault()
    const err = {}
    if (!reason) err.reason = 'Pilih satu alasan.'
    if (note.trim().length < 10) err.note = 'Catatan minimal 10 karakter.'
    setErrors(err)
    if (!Object.keys(err).length) onSubmit(reason, note.trim())
  }
  return (
    <form onSubmit={submit} noValidate className="space-y-4">
      <p className="text-sm text-muted">Pelapor membaca alasan dan catatan ini, lalu bisa memperbaiki laporannya.</p>
      <div>
        <div role="group" aria-label="Alasan penolakan" className="flex flex-wrap gap-2">
          {Object.entries(REASON_LABEL).map(([k, label]) => <button key={k} type="button" aria-pressed={reason === k} onClick={() => setReason(k)} className={chipCls(reason === k)}>{label}</button>)}
        </div>
        {errors.reason && <p role="alert" className="mt-1.5 text-xs font-medium text-danger">{errors.reason}</p>}
      </div>
      <Field as="textarea" rows={3} label="Catatan untuk pelapor" placeholder="Contoh: foto terlalu gelap, tolong kirim foto siang hari." hint="Minimal 10 karakter." value={note} error={errors.note} onChange={e => setNote(e.target.value)} />
      <div className="grid grid-cols-2 gap-2.5 lg:flex lg:justify-end">
        <Button type="button" variant="outline" disabled={busy} onClick={onCancel}>Kembali</Button>
        <Button type="submit" variant="danger" loading={busy}>Tolak laporan</Button>
      </div>
    </form>
  )
}

function Photos({ report: r }) {
  const [index, setIndex] = useState(0)
  const shown = r.photos[index]
  if (!shown) return <div className="flex h-40 items-center justify-center gap-2 bg-subtle text-sm text-muted lg:h-52"><ImageOff size={18} aria-hidden="true" />Tidak ada foto bukti</div>
  return (
    <div>
      <div className="relative bg-subtle">
        <img src={shown.url} alt={`Foto bukti ${r.title}`} className="h-56 w-full object-cover sm:h-[300px]" />
        <a href={shown.url} target="_blank" rel="noreferrer" className="absolute bottom-3 right-3 inline-flex min-h-10 items-center gap-1.5 rounded-full bg-surface px-3.5 text-[13px] font-bold text-ink shadow-card transition hover:text-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"><Maximize2 size={14} aria-hidden="true" />Foto penuh</a>
      </div>
      {r.photos.length > 1 && (
        <div className="no-scrollbar flex gap-2 overflow-x-auto px-4 pt-3 lg:px-6">
          {r.photos.map((p, i) => <button key={p.id} type="button" onClick={() => setIndex(i)} aria-label={`Lihat foto ${i + 1}`} aria-pressed={i === index} className={cx('h-14 w-14 shrink-0 overflow-hidden rounded-ctl border-2 transition', i === index ? 'border-brand' : 'border-transparent opacity-70 hover:opacity-100')}><img src={p.url} alt="" className="h-full w-full object-cover" /></button>)}
        </div>
      )}
    </div>
  )
}

// Satu laporan antrean dengan keputusannya. onDecided dipanggil setelah keputusan tersimpan,
// onNext saat Admin siap ke laporan berikutnya. Pasang dengan key={id} supaya isi lama tidak tertinggal.
export default function ReviewPanel({ id, position, onBack, onDecided, onNext }) {
  const { toast } = useApp()
  const wide = useWide()
  const s = useAsync(() => getReport(id, 'admin'), [id])
  const [rejecting, setRejecting] = useState(false)
  const [busy, setBusy] = useState(false)
  // Formulir penolakan muncul di bawah kartu, jadi layar digeser supaya langsung terlihat.
  const formBox = useRef(null)
  useEffect(() => { if (rejecting) formBox.current?.scrollIntoView({ block: 'end' }) }, [rejecting])

  const act = async (run, after) => {
    setBusy(true)
    try { await run(); after() } catch (e) {
      // 409: sudah diputuskan Admin lain atau dibatalkan pelapor. Keluarkan dari antrean dan tampilkan status terbarunya.
      if (e.status === 409) { setRejecting(false); onDecided(id); s.reload(true) } else toast(e.message, 'error')
    } finally { setBusy(false) }
  }
  const approve = () => act(() => approveReport(id), () => { s.mutate(r => ({ ...r, status: 'approved' })); onDecided(id) })
  const reject = (reason, note) => act(() => rejectReport(id, reason, note), () => { toast('Laporan ditolak.'); onDecided(id); onNext() })
  const forward = () => act(() => forwardReport(id), () => { toast('Laporan terkirim ke Pemerintah.'); onNext() })
  const rejectForm = <RejectForm busy={busy} onSubmit={reject} onCancel={() => setRejecting(false)} />

  return (
    <div className="min-w-0 max-lg:pb-40">
      <div className="mb-3 flex items-center gap-3 lg:hidden">
        <button type="button" onClick={onBack} aria-label="Kembali ke daftar laporan" className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-line bg-surface text-ink"><ArrowLeft size={18} /></button>
        <p className="text-[17px] font-bold text-ink">{position || 'Tinjau laporan'}</p>
      </div>
      <Async state={s}>{r => (
        <article aria-labelledby="review-title" className="overflow-clip rounded-card bg-surface shadow-card">
          <Photos report={r} />
          <div className="space-y-5 p-4 lg:p-6">
            <div className="space-y-2">
              <p className="text-[13px] text-muted">{r.code || `#${r.id}`}</p>
              <h2 id="review-title" className="text-[22px] font-extrabold leading-tight tracking-tight text-ink lg:text-[26px]">{r.title}</h2>
              <p className="flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-muted">
                {r.location && <span className="inline-flex items-center gap-1.5"><MapPin size={15} className="shrink-0" aria-hidden="true" />{r.location}</span>}
                <span className="inline-flex items-center gap-1.5"><User size={15} className="shrink-0" aria-hidden="true" />{[r.author, fmtDate(r.date)].filter(Boolean).join(', ')}</span>
              </p>
            </div>
            <div className="grid gap-5 xl:grid-cols-[3fr_2fr]">
              <div className="min-w-0 space-y-3.5">
                <p className="whitespace-pre-line break-words text-[15px] leading-relaxed text-ink">{r.description}</p>
                <p className="flex flex-wrap gap-x-4 gap-y-1.5 text-sm font-semibold text-ink">
                  <Urgency level={r.criticality} />
                  <span className="inline-flex items-center gap-1.5"><ThumbsUp size={15} aria-hidden="true" />{r.likesCount > 0 ? `${r.likesCount} warga mendukung` : 'Belum ada dukungan'}</span>
                </p>
                <Link to={`/admin/reports/${r.id}`} className="inline-flex min-h-11 items-center text-sm font-bold text-brand hover:underline">Buka detail dan peta</Link>
              </div>
              {r.aiValidation && (
                <section aria-labelledby="review-ai" className="self-start rounded-2xl bg-subtle p-4">
                  <h3 id="review-ai" className="flex items-center gap-2 text-sm font-bold text-ink"><Sparkles size={16} className="shrink-0" aria-hidden="true" />{AI_TITLE[r.aiValidation.verdict] || 'Hasil pemeriksaan AI'}</h3>
                  {r.aiValidation.reasons.length > 0 && <ul className="mt-2.5 list-disc space-y-2 pl-5 text-sm leading-relaxed text-on-quiet">{r.aiValidation.reasons.map((x, i) => <li key={i}>{x}</li>)}</ul>}
                </section>
              )}
            </div>
          </div>

          {r.status === 'admin_review' ? (
            rejecting && wide
              ? <div ref={formBox} className="scroll-mb-4 border-t border-line p-6"><h3 className="mb-1 text-[17px] font-extrabold text-ink">Mengapa laporan ini ditolak?</h3>{rejectForm}</div>
              : <div data-decision-bar className={cx(BAR, 'flex items-center justify-between gap-4 bg-surface lg:border-t lg:border-line')}>
                <p className="hidden text-[15px] font-bold text-ink lg:block">Apa keputusan Anda?</p>
                <div className="grid flex-1 grid-cols-2 gap-2.5 lg:flex lg:flex-none">
                  <Button variant="danger-outline" className="min-h-12 px-6 text-[15px]" disabled={busy} onClick={() => setRejecting(true)}>Tolak</Button>
                  <Button className="min-h-12 px-7 text-[15px]" loading={busy && !rejecting} onClick={approve}>Setujui</Button>
                </div>
              </div>
          ) : r.status === 'approved' ? (
            <div data-decision-bar role="status" className={cx(BAR, 'flex flex-col gap-3 bg-brand-50 text-on-brand-50 lg:flex-row lg:items-center lg:justify-between')}>
              <div><p className="text-[17px] font-extrabold">Laporan disetujui</p><p className="mt-1 text-sm leading-relaxed">Teruskan sekarang supaya Pemerintah bisa menjadwalkan perbaikannya.</p></div>
              <div className="flex shrink-0 flex-col-reverse gap-1.5 lg:flex-row lg:gap-2.5">
                <button type="button" disabled={busy} onClick={onNext} className="min-h-11 rounded-full px-5 text-[15px] font-bold transition hover:bg-brand/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">Nanti saja</button>
                <Button className="min-h-12 text-[15px]" loading={busy} onClick={forward}><Send size={16} />Teruskan ke Pemerintah</Button>
              </div>
            </div>
          ) : (
            <div data-decision-bar role="status" className={cx(BAR, 'flex items-center justify-between gap-4 bg-subtle')}>
              <p className="text-sm text-ink">Laporan ini tidak lagi menunggu keputusan. Statusnya sekarang: <b className="font-bold">{STATUS_LABEL[r.status] || r.status}</b>.</p>
              <Button variant="outline" className="shrink-0" onClick={() => { onDecided(id); onNext() }}>Kembali ke antrean</Button>
            </div>
          )}
        </article>
      )}</Async>
      <Modal open={rejecting && !wide} title="Mengapa laporan ini ditolak?" onClose={() => !busy && setRejecting(false)}>{rejectForm}</Modal>
    </div>
  )
}
