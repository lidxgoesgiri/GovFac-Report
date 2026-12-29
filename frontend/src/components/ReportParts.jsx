import { useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowLeft, Check, ImageOff, Maximize2, ThumbsUp, User } from 'lucide-react'
import { Card, Urgency, cx, fmtDate, fmtDateTime } from './ui'
import { LocationPreviewMap } from './LocationMap'
import { PIPELINE } from '../constants'

// Potongan halaman detail laporan yang bentuknya sama untuk semua peran.

export function Photos({ report: r, tall }) {
  const [index, setIndex] = useState(0)
  const shown = r.photos[index]
  if (!shown) return <div className="flex h-40 items-center justify-center gap-2 bg-subtle text-sm text-muted lg:h-52"><ImageOff size={18} aria-hidden="true" />Tidak ada foto bukti</div>
  return (
    <div>
      <div className="relative bg-subtle">
        <img src={shown.url} alt={`Foto bukti ${r.title}`} className={cx('w-full object-cover', tall ? 'h-56 sm:h-[400px]' : 'h-56 sm:h-[300px]')} />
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

export function ReportHeading({ report: r, backTo, backLabel, action }) {
  return (
    <header>
      <Link to={backTo} className="mb-2 hidden min-h-11 items-center gap-1.5 text-sm font-semibold text-muted transition hover:text-brand lg:inline-flex print:hidden"><ArrowLeft size={16} aria-hidden="true" />{backLabel}</Link>
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0 flex-1 basis-96 space-y-2">
          <h1 className="text-[24px] font-semibold leading-tight tracking-tight text-ink sm:text-[34px]">{r.title}</h1>
          <p className="flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-muted">
            <span>{r.code || `#${r.id}`}</span>
            <span className="inline-flex items-center gap-1.5"><User size={15} className="shrink-0" aria-hidden="true" />{[r.author, fmtDate(r.date)].filter(Boolean).join(', ')}</span>
            <span className="font-semibold text-ink"><Urgency level={r.criticality} /></span>
            <span className="inline-flex items-center gap-1.5 font-semibold text-ink"><ThumbsUp size={15} aria-hidden="true" />{r.likesCount > 0 ? `${r.likesCount} warga mendukung` : 'Belum ada dukungan'}</span>
          </p>
        </div>
        {action}
      </div>
    </header>
  )
}

export function ReportContent({ report: r }) {
  return (
    <>
      <section aria-label="Foto dan keterangan" className="overflow-hidden rounded-card bg-surface shadow-card">
        <Photos report={r} tall />
        <div className="space-y-4 p-4 lg:p-6">
          <div>
            <h2 className="mb-1.5 text-lg font-extrabold text-ink">Keterangan</h2>
            <p className="max-w-[68ch] whitespace-pre-line break-words text-[15px] leading-relaxed text-ink">{r.description}</p>
          </div>
          {r.tags.length > 0 && <ul className="flex flex-wrap gap-2" aria-label="Tag">{r.tags.map(t => <li key={t} className="rounded-full bg-subtle px-3 py-1 text-[13px] font-semibold text-ink">#{t}</li>)}</ul>}
        </div>
      </section>
      {r.latitude != null && r.longitude != null && (
        <Card><h2 className="mb-3 text-lg font-extrabold text-ink">Lokasi</h2><LocationPreviewMap latitude={r.latitude} longitude={r.longitude} location={r.location} height="h-52" /></Card>
      )}
    </>
  )
}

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

// Tiap tahap: nama setelah selesai, lalu nama selama masih ditunggu.
const STEPS = {
  ai_validation: [r => `Dikirim ${r.author || 'warga'}`],
  admin_review: [() => 'Lolos pemeriksaan AI', 'Sedang diperiksa AI'],
  approved: [() => 'Disetujui Admin', 'Menunggu keputusan Admin'],
  forwarded: [() => 'Diteruskan ke Pemerintah', 'Menunggu diteruskan ke Pemerintah'],
  gov_approved: [r => `Disahkan ${r.signer?.name || 'Pemerintah'}`, 'Menunggu pengesahan Pemerintah'],
  scheduled: [() => 'Dijadwalkan', 'Menunggu jadwal perbaikan'],
}
// Tahap laporan beserta catatannya. waiting mengganti nama tahap yang sedang ditunggu, misalnya "Menunggu pengesahan Anda".
export function ReportJourney({ report: r, waiting }) {
  const current = PIPELINE.indexOf(r.status)
  return (
    <section aria-labelledby="journey" className="rounded-card bg-surface p-4 shadow-card sm:p-5">
      <div className="mb-4 flex items-center justify-between gap-3"><h2 id="journey" className="text-lg font-extrabold text-ink">Perjalanan laporan</h2><span className="shrink-0 text-[13px] font-semibold text-muted">Tahap {current + 1} dari {PIPELINE.length}</span></div>
      <ol>{PIPELINE.map((status, i) => {
        const done = i <= current, next = i === current + 1
        const [label, pending] = STEPS[status]
        const h = done && [...r.history].reverse().find(x => x.status === status)
        // Laporan yang diedit melewati validasi AI lagi, jadi tanggal kirimnya diambil dari laporannya.
        const at = i === 0 ? r.date : h?.at
        return (
          <li key={status} className="relative flex gap-3 pb-5 last:pb-0">
            {i < PIPELINE.length - 1 && <span className={cx('absolute -bottom-0.5 left-[11px] top-6 w-0.5', done ? 'bg-brand' : 'bg-line')} aria-hidden="true" />}
            <span className={cx('z-10 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-2', done ? 'border-brand bg-brand text-white' : next ? 'border-brand bg-surface' : 'border-line bg-surface')} aria-hidden="true">{done ? <Check size={13} strokeWidth={3} /> : next && <span className="h-2.5 w-2.5 rounded-full bg-brand" />}</span>
            <div className="min-w-0 space-y-0.5 pt-0.5 text-[13px]">
              <p className={cx('text-sm', done ? 'font-bold text-ink' : next ? 'font-extrabold text-ink' : 'font-medium text-muted')}>{done || !next ? label(r) : waiting || pending}</p>
              {at && <p className="text-muted">{fmtDateTime(at)}{i > 0 && h.actor && `, ${h.actor}`}</p>}
              {i > 0 && h?.note && <p className="break-words leading-relaxed text-ink">{h.note}</p>}
              {status === 'gov_approved' && done && r.signature && <><p className="text-muted">{r.signer?.title}</p><img src={r.signature} alt={`Tanda tangan ${r.signer?.name || 'pejabat'}`} className="!mt-2 h-16 rounded-ctl bg-white p-1.5 ring-1 ring-line" /></>}
            </div>
          </li>
        )
      })}</ol>
    </section>
  )
}
