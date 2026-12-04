// Dashboard pribadi transkrip panggilan (Sprint 6). Hanya terbuka untuk pemilik (OWNER_EMAIL di backend).
import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, ArrowLeftRight, RotateCcw, Search, Trash2 } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Button, Card, Empty, Modal, PageHeader, Pager, cx } from '../components/ui'
import { callAudioUrl, deleteCall, getCall, getCallActionItems, getCalls, retryCall, setCallActionItemDone, swapCallSpeakers } from '../services'

// Nilai sama dengan enum CallStatus dan Transcript::TAGS di backend.
const CALL_STATUS_LABEL = { pending: 'Menunggu', processing: 'Diproses', done: 'Selesai', failed: 'Gagal' }
const CALL_STATUS_STYLE = {
  pending: 'bg-slate-100 text-slate-700 ring-1 ring-slate-200',
  processing: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200',
  done: 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200',
  failed: 'bg-rose-50 text-rose-800 ring-1 ring-rose-200',
}
const TAG_LABEL = { keluarga: 'Keluarga', teman: 'Teman', pekerjaan: 'Pekerjaan', klien: 'Klien', janji_temu: 'Janji temu', keuangan: 'Keuangan', kesehatan: 'Kesehatan', lainnya: 'Lainnya' }

// Rekaman diberi nama dan dibaca dalam zona waktu ponsel.
const fmtCallTime = iso => (iso ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(iso)) : '-')
const fmtDuration = s => (s == null ? '-' : `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`)
const fmtOffset = ms => fmtDuration(Math.floor(ms / 1000))

const CallStatusBadge = ({ status }) => <span className={cx('inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-xs font-semibold', CALL_STATUS_STYLE[status] || CALL_STATUS_STYLE.pending)}>{CALL_STATUS_LABEL[status] || status}</span>
const Tags = ({ tags }) => tags.length > 0 && <div className="mt-1.5 flex flex-wrap gap-1">{tags.map(t => <span key={t} className="rounded-md bg-canvas px-1.5 py-0.5 text-xs text-muted">{TAG_LABEL[t] || t}</span>)}</div>
const SELECT = 'rounded-ctl border border-line bg-white px-3 py-2.5 text-[13px] font-medium text-ink'

export function CallFeed() {
  const [filters, setFilters] = useState({ q: '', tag: '', status: '', page: 1 })
  const [keyword, setKeyword] = useState('')
  const s = useAsync(() => getCalls(filters), [filters.q, filters.tag, filters.status, filters.page])
  const apply = changes => setFilters(f => ({ ...f, page: 1, ...changes }))

  return (
    <>
      <PageHeader title="Transkrip panggilan" sub="Rekaman telepon dari folder Drive, ditranskripsi dan diringkas oleh Gemini." />
      <form onSubmit={e => { e.preventDefault(); apply({ q: keyword.trim() }) }} className="mb-4 flex flex-col gap-2.5 rounded-card border border-line bg-white p-3 shadow-card sm:flex-row">
        <label className="relative flex-1">
          <span className="sr-only">Cari kata di semua transkrip</span>
          <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" />
          <input type="search" value={keyword} onChange={e => setKeyword(e.target.value)} maxLength={100} placeholder="Cari kata di semua transkrip" className="w-full rounded-ctl border border-line bg-white py-2.5 pl-10 pr-3 text-[13px] outline-none focus:border-brand focus:ring-3 focus:ring-brand/15" />
        </label>
        <select aria-label="Kategori" value={filters.tag} onChange={e => apply({ tag: e.target.value })} className={SELECT}>
          <option value="">Semua kategori</option>
          {Object.entries(TAG_LABEL).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
        <select aria-label="Status" value={filters.status} onChange={e => apply({ status: e.target.value })} className={SELECT}>
          <option value="">Semua status</option>
          {Object.entries(CALL_STATUS_LABEL).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
        <Button type="submit">Cari</Button>
      </form>
      <Async state={s}>{({ items, meta }) => items.length === 0 ? <Empty text="Belum ada panggilan yang cocok." /> : <>
        <ul className="overflow-hidden rounded-card border border-line bg-white shadow-card">
          {items.map((c, i) => <li key={c.id} className={cx(i > 0 && 'border-t border-line')}>
            <Link to={`/calls/${c.id}`} className="group block px-4 py-3.5 transition hover:bg-brand-50/60 sm:px-5">
              <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm font-semibold text-ink group-hover:text-brand">{c.label}</span>
                <CallStatusBadge status={c.status} />
                <span className="ml-auto text-xs text-muted">{fmtCallTime(c.calledAt)} · {fmtDuration(c.durationSeconds)}</span>
              </div>
              <Tags tags={c.tags} />
              {c.match ? <p className="mt-1.5 text-sm text-ink">“{c.match}”</p> : c.excerpt && <p className="mt-1.5 line-clamp-2 text-sm text-muted">{c.excerpt}</p>}
            </Link>
          </li>)}
        </ul>
        <Pager meta={meta} onPage={page => setFilters(f => ({ ...f, page }))} />
      </>}</Async>
    </>
  )
}

export function CallDetail() {
  const { id } = useParams()
  const nav = useNavigate()
  const { toast } = useApp()
  const s = useAsync(() => getCall(id), [id])
  const [call, setCall] = useState(null)
  const [busy, setBusy] = useState('')
  const [confirmDelete, setConfirmDelete] = useState(false)
  const player = useRef(null)

  useEffect(() => { if (s.data) setCall(s.data) }, [s.data])

  // Rekaman yang masih menunggu atau diproses dicek ulang tiap 15 detik.
  const waiting = call && (call.status === 'pending' || call.status === 'processing')
  useEffect(() => {
    if (!waiting) return
    const t = setInterval(() => getCall(id).then(setCall).catch(() => {}), 15000)
    return () => clearInterval(t)
  }, [waiting, id])

  const run = async (name, fn, success) => {
    setBusy(name)
    try {
      const result = await fn()
      if (result) setCall(result)
      if (success) toast(success)
      return true
    } catch (e) {
      toast(e.message, 'error')
      return false
    } finally {
      setBusy('')
    }
  }

  const playFrom = ms => {
    if (!player.current) return
    player.current.currentTime = ms / 1000
    player.current.play()
  }

  const toggleItem = item => run(`item-${item.id}`, async () => {
    const updated = await setCallActionItemDone(item.id, !item.done)
    return { ...call, actionItems: call.actionItems.map(x => (x.id === item.id ? { ...x, done: updated.done } : x)) }
  })

  const destroy = async () => {
    if (await run('delete', () => deleteCall(call.id), 'Panggilan dan rekamannya sudah dihapus permanen.')) nav('/calls')
    setConfirmDelete(false)
  }

  return (
    <Async state={{ ...s, data: call ?? s.data }}>{() => call && (
      <>
        <Link to="/calls" className="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-ink"><ArrowLeft size={15} />Semua panggilan</Link>
        <PageHeader
          title={call.label}
          sub={<>{fmtCallTime(call.calledAt)} · {fmtDuration(call.durationSeconds)}{call.phoneNumber && call.phoneNumber !== call.label && ` · ${call.phoneNumber}`}</>}
          action={<CallStatusBadge status={call.status} />}
        />
        <Tags tags={call.tags} />

        <div className="mt-5 grid gap-5 lg:grid-cols-[1fr_340px]">
          <div className="space-y-5">
            {call.status === 'failed' && <div className="rounded-card border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
              <p>{call.error || 'Pemrosesan gagal.'}</p>
              <Button variant="danger" className="mt-3" loading={busy === 'retry'} onClick={() => run('retry', () => retryCall(call.id), 'Panggilan masuk antrean lagi.')}><RotateCcw size={15} />Proses ulang</Button>
            </div>}
            {waiting && <p className="rounded-card border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">Rekaman ini sedang menunggu atau diproses. Halaman ini diperbarui sendiri.</p>}

            {call.summary && <Card title="Ringkasan"><p className="whitespace-pre-line text-sm leading-relaxed text-ink">{call.summary}</p></Card>}

            {call.segments.length > 0 && <Card>
              <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-[15px] font-semibold text-ink">Transkrip</h2>
                <Button variant="outline" loading={busy === 'swap'} onClick={() => run('swap', () => swapCallSpeakers(call.id))}><ArrowLeftRight size={15} />Tukar label Saya dan Lawan</Button>
              </div>
              {call.oneSided && <p className="mb-3 rounded-ctl bg-amber-50 p-3 text-sm text-amber-800">Hanya satu suara yang terekam. Periksa pengaturan Cube ACR Helper.</p>}
              <ol className="space-y-2">
                {call.segments.map(seg => <li key={seg.id} className={cx('flex', seg.mine ? 'justify-end' : 'justify-start')}>
                  <button type="button" onClick={() => playFrom(seg.startMs)} disabled={!call.audioAvailable} title={call.audioAvailable ? 'Putar dari sini' : undefined}
                    className={cx('max-w-[85%] rounded-2xl px-3.5 py-2 text-left text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-default', seg.mine ? 'bg-brand text-white enabled:hover:bg-brand-hover' : 'border border-line bg-white text-ink enabled:hover:bg-canvas')}>
                    <span className="block text-xs opacity-75">{seg.mine ? 'Saya' : 'Lawan'} · {fmtOffset(seg.startMs)}</span>
                    {seg.text}
                  </button>
                </li>)}
              </ol>
            </Card>}
          </div>

          <div className="space-y-5">
            <Card title="Rekaman">
              {call.audioAvailable
                ? <audio ref={player} src={callAudioUrl(call.id)} controls preload="metadata" className="w-full" />
                : <p className="text-sm text-muted">{call.audioDeleted ? 'Audio sudah dihapus sesuai masa simpan.' : 'Audio belum tersedia.'}</p>}
            </Card>

            {call.actionItems.length > 0 && <Card title="Tugas">
              <ul className="space-y-2">
                {call.actionItems.map(item => <li key={item.id}>
                  <label className="flex items-start gap-2.5 text-sm">
                    <input type="checkbox" checked={item.done} disabled={busy === `item-${item.id}`} onChange={() => toggleItem(item)} className="mt-0.5 h-4 w-4 accent-brand" />
                    <span className={item.done ? 'text-muted line-through' : 'text-ink'}>{item.description}</span>
                  </label>
                </li>)}
              </ul>
            </Card>}

            <Card title="Hapus permanen">
              <p className="mb-3 text-sm text-muted">Rekaman di Google Drive, salinan di Gemini, transkrip, ringkasan, dan tugasnya ikut terhapus.</p>
              <Button variant="danger" disabled={call.status === 'processing'} onClick={() => setConfirmDelete(true)}><Trash2 size={15} />Hapus permanen</Button>
            </Card>
          </div>
        </div>

        <Modal open={confirmDelete} title="Hapus panggilan ini?" onClose={() => setConfirmDelete(false)}>
          <p className="text-sm text-muted">Rekaman di Google Drive, salinan di Gemini, transkrip, ringkasan, dan tugasnya akan dihapus dan tidak bisa dikembalikan.</p>
          <div className="mt-5 flex justify-end gap-2">
            <Button variant="outline" onClick={() => setConfirmDelete(false)}>Batal</Button>
            <Button variant="danger" loading={busy === 'delete'} onClick={destroy}>Hapus permanen</Button>
          </div>
        </Modal>
      </>
    )}</Async>
  )
}

export function CallActionItems() {
  const { toast } = useApp()
  const s = useAsync(() => getCallActionItems(), [])
  const [doneIds, setDoneIds] = useState([])

  const complete = async item => {
    setDoneIds(ids => [...ids, item.id])
    try {
      await setCallActionItemDone(item.id, true)
    } catch (e) {
      setDoneIds(ids => ids.filter(x => x !== item.id))
      toast(e.message, 'error')
    }
  }

  return (
    <>
      <PageHeader title="Tugas dari panggilan" sub="Janji dan tindak lanjut yang belum selesai, dari panggilan terbaru." />
      <Async state={s}>{items => {
        const open = items.filter(i => !doneIds.includes(i.id))
        if (!open.length) return <Empty text="Semua tugas sudah selesai." />
        return <ul className="overflow-hidden rounded-card border border-line bg-white shadow-card">
          {open.map((item, i) => <li key={item.id} className={cx('flex items-start gap-3 px-4 py-3.5 sm:px-5', i > 0 && 'border-t border-line')}>
            <input type="checkbox" onChange={() => complete(item)} aria-label={`Tandai selesai: ${item.description}`} className="mt-0.5 h-4 w-4 accent-brand" />
            <div className="min-w-0">
              <p className="text-sm text-ink">{item.description}</p>
              {item.call && <Link to={`/calls/${item.call.id}`} className="text-xs text-muted hover:text-brand">{item.call.label} · {fmtCallTime(item.call.calledAt)}</Link>}
            </div>
          </li>)}
        </ul>
      }}</Async>
    </>
  )
}
