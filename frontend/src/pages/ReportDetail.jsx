import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, FileDown, Pencil, Send, XCircle, BadgeCheck, ImageOff, MapPin, CalendarDays, User, ShieldCheck, AlertTriangle } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Button, Card, Field, Modal, SignaturePad, StatusBadge, StatusPipeline, fmtDate, fmtDateTime } from '../components/ui'
import { FEATURES, downloadReportPdf, getReport, updateReport } from '../services'
import { CRITICALITY_LABEL, EDITABLE, PIPELINE, REASON_LABEL, STATUS_LABEL } from '../constants'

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

// Satu halaman detail untuk semua role. Aksi ditampilkan sesuai role & status.
// Pelapor membaca data dari API (PBI-7). Aksi Admin dan Pemerintah (verifikasi, teruskan, setujui)
// belum disambungkan ke endpoint-nya, jadi masih berjalan di data contoh lewat updateReport.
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
  const [decision, setDecision] = useState({ reason: '', note: '', errors: {} })
  const [sign, setSign] = useState({ name: user.name, title: '', sig: null, errors: {} })

  const act = async (patch, note, msg, actor) => {
    setBusy(true)
    try { await updateReport(id, patch, note, actor); toast(msg); setModal(null); s.reload() }
    catch (e) { toast(e.message, 'error') } finally { setBusy(false) }
  }
  const pdf = async r => {
    setPdfBusy(true)
    try { await downloadReportPdf(r, role) } catch (e) { toast(e.message, 'error') } finally { setPdfBusy(false) }
  }
  const reject = () => {
    const errors = {}
    if (!decision.reason) errors.reason = 'Pilih kategori alasan penolakan.'
    if (decision.note.trim().length < 10) errors.note = 'Catatan penolakan minimal 10 karakter.'
    setDecision(d => ({ ...d, errors }))
    if (!Object.keys(errors).length) act({ status: 'rejected', reason: decision.reason }, decision.note.trim(), 'Laporan ditolak.', user)
  }
  const approveSigned = () => {
    const errors = {}
    if (!sign.name.trim()) errors.name = 'Nama pejabat wajib diisi.'
    if (!sign.title.trim()) errors.title = 'Jabatan wajib diisi.'
    if (!sign.sig) errors.sig = 'Bubuhkan tanda tangan terlebih dahulu.'
    setSign(v => ({ ...v, errors }))
    if (!Object.keys(errors).length) {
      act({ status: 'gov_approved', signature: sign.sig, signer: { name: sign.name.trim(), title: sign.title.trim() } },
        `Laporan disahkan dengan tanda tangan digital oleh ${sign.name.trim()} (${sign.title.trim()}).`, 'Laporan disahkan.', user)
    }
  }

  return (
    <>
      <button onClick={() => nav(-1)} className="mb-4 hidden items-center gap-1.5 text-sm font-semibold text-muted transition hover:text-brand lg:inline-flex print:hidden"><ArrowLeft className="h-4 w-4" />Kembali</button>
      <Async state={s}>{r => {
        const own = r.userId === user.id
        const editable = role === 'user' && own && EDITABLE.includes(r.status)
        const canEdit = editable && FEATURES.editReport
        const canCancel = editable && FEATURES.cancelReport
        const canDecide = role === 'admin' && r.status === 'admin_review'
        const canForward = role === 'admin' && r.status === 'approved'
        const canSign = role === 'government' && r.status === 'forwarded'
        const shown = r.photos[Math.min(photo, r.photos.length - 1)]
        const pdfLabel = role === 'admin' ? 'Export PDF' : 'Lihat PDF resmi'

        const actions = <>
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
                  <Button loading={busy} onClick={() => act({ status: 'approved' }, decision.note.trim() || 'Laporan disetujui Admin.', 'Laporan disetujui.', user)}><ShieldCheck size={16} />Setujui</Button>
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
              {canEdit && <Link to={`/user/reports/${r.id}/edit`} className="block"><Button variant={r.status === 'rejected' ? 'primary' : 'outline'} className="w-full"><Pencil size={16} />{r.status === 'rejected' ? 'Perbaiki laporan' : 'Edit laporan'}</Button></Link>}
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
                {!wide && actions}
                {r.schedule && <Card title="Jadwal perbaikan"><p className="text-sm font-semibold text-brand">{fmtDate(r.schedule.date)}</p>{r.schedule.note && <p className="mt-1 text-sm text-muted">{r.schedule.note}</p>}</Card>}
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
              <p className="mb-4 text-sm text-muted">Laporan akan ditandai Dibatalkan dan tidak diproses lebih lanjut.</p>
              <div className="flex justify-end gap-2"><Button variant="outline" onClick={() => setModal(null)}>Kembali</Button><Button variant="danger" loading={busy} onClick={() => act({ status: 'cancelled' }, 'Laporan dibatalkan oleh pelapor.', 'Laporan dibatalkan.')}>Ya, batalkan</Button></div>
            </Modal>
            <Modal open={modal === 'send'} title="Teruskan ke Pemerintah?" onClose={() => setModal(null)}>
              <p className="mb-4 text-sm text-muted">Laporan ditandai Diteruskan dan muncul di dashboard Pemerintah.</p>
              <div className="flex justify-end gap-2"><Button variant="outline" onClick={() => setModal(null)}>Kembali</Button><Button loading={busy} onClick={() => act({ status: 'forwarded' }, 'Laporan diteruskan Admin ke Pemerintah.', 'Laporan terkirim ke Pemerintah.', user)}>Teruskan</Button></div>
            </Modal>
          </div>
        )
      }}</Async>
    </>
  )
}
