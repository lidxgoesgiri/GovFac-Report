// Modul Hotline Pengaduan khusus Admin (PBI-28 s.d. PBI-38).
import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useOutletContext, useParams, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowLeftRight, ArrowUpRight, Clock, FileCheck2, FilePlus2, Phone, RotateCcw, SlidersHorizontal, Trash2, X } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, useDebounced, Async, Button, Card, DateRange, Empty, Field, Modal, PageHeader, Pager, SearchField, Segmented, StatusBadge, cx, validRange } from '../components/ui'
import { LocationPicker } from '../components/LocationMap'
import {
  callAudioUrl,
  createReportFromCall,
  deleteCall,
  getCall,
  getCallActionItems,
  getCalls,
  retryCall,
  setCallActionItemDone,
  suggestTags,
  swapCallSpeakers,
} from '../services'
import { REPORT_LIMITS as LIMIT } from '../constants'

// Nilai status dan kategori sama dengan enum CallStatus dan CallCategory di backend.
const CALL_STATUS_LABEL = { pending: 'Menunggu', processing: 'Diproses', done: 'Selesai', failed: 'Gagal' }
const CALL_STATUS_STYLE = {
  pending: 'bg-slate-100 text-slate-700 ring-1 ring-slate-200 dark:bg-[#232B27] dark:text-[#AEB8B2] dark:ring-[#36413B]',
  processing: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-[#3A2A0C] dark:text-[#FCD58A] dark:ring-[#6B4E16]',
  done: 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-[#0D3324] dark:text-[#8EE6BD] dark:ring-[#1B5A3E]',
  failed: 'bg-rose-50 text-rose-800 ring-1 ring-rose-200 dark:bg-[#3A1515] dark:text-[#FFB4B4] dark:ring-[#6B2424]',
}
const CATEGORY_LABEL = {
  facility_report: 'Laporan fasilitas',
  information: 'Informasi',
  complaint_other: 'Keluhan lain',
  not_relevant: 'Tidak relevan',
}
const CATEGORY_STYLE = {
  facility_report: 'bg-brand-50 text-on-brand-50 ring-1 ring-brand/25',
  information: 'bg-sky-50 text-sky-800 ring-1 ring-sky-200 dark:bg-[#0C2A3D] dark:text-[#9FD8FA] dark:ring-[#1D4A66]',
  complaint_other: 'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-[#3A2A0C] dark:text-[#FCD58A] dark:ring-[#6B4E16]',
  not_relevant: 'bg-slate-100 text-slate-600 ring-1 ring-slate-200 dark:bg-[#232B27] dark:text-[#AEB8B2] dark:ring-[#36413B]',
}

const fmtCallTime = iso => (iso ? new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(iso)) : '-')
const fmtDuration = s => (s == null ? '-' : `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`)
const fmtLength = s => (s == null ? null : [s >= 60 && `${Math.floor(s / 60)} menit`, s % 60 > 0 && `${s % 60} detik`].filter(Boolean).join(' ') || '0 detik')
const fmtOffset = ms => fmtDuration(Math.floor(ms / 1000))

const CallStatusBadge = ({ status }) => (
  <span className={cx('inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold', CALL_STATUS_STYLE[status] || CALL_STATUS_STYLE.pending)}>
    {CALL_STATUS_LABEL[status] || status}
  </span>
)

const CallCategoryBadge = ({ category }) => {
  if (!category) return null
  return (
    <span className={cx('inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold', CATEGORY_STYLE[category] || CATEGORY_STYLE.not_relevant)}>
      {CATEGORY_LABEL[category] || category}
    </span>
  )
}

const SuggestedTags = ({ tags }) => (
  tags?.length > 0 && (
    <div className="mt-2 flex flex-wrap gap-1.5">
      {tags.map(t => (
        <span key={t} className="rounded-full bg-subtle px-2.5 py-0.5 text-xs font-medium text-muted">#{t}</span>
      ))}
    </div>
  )
)

const SELECT = 'min-h-11 w-full rounded-ctl border border-line bg-surface px-3 py-2 text-base font-medium text-ink outline-none focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-[13px]'

// Aturan tag sesuai CreateReportFromCallRequest di backend: huruf, angka, garis bawah, atau tanda hubung.
const cleanTag = v => v.trim().replace(/^#+/, '').replace(/\s+/g, '_').toLowerCase()
const TAG_OK = /^[\p{L}\p{N}_-]+$/u

function CallTagInput({ value, onChange, error }) {
  const [text, setText] = useState('')
  const [hints, setHints] = useState([])
  const [warn, setWarn] = useState('')

  useEffect(() => {
    const q = cleanTag(text)
    const t = setTimeout(() => { suggestTags(q).then(setHints).catch(() => setHints([])) }, 250)
    return () => clearTimeout(t)
  }, [text])

  const add = raw => {
    const tag = cleanTag(raw)
    if (!tag) return
    if (!TAG_OK.test(tag)) return setWarn('Tagar hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.')
    if (tag.length > LIMIT.tagLength) return setWarn(`Tagar maksimal ${LIMIT.tagLength} karakter.`)
    if (value.includes(tag)) return setText('')
    if (value.length >= LIMIT.tags) return setWarn(`Maksimal ${LIMIT.tags} tagar.`)
    onChange([...value, tag])
    setText('')
    setWarn('')
  }

  const onKeyDown = e => {
    if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(text) }
    if (e.key === 'Backspace' && !text && value.length) onChange(value.slice(0, -1))
  }

  const rest = hints.filter(h => !value.includes(h))

  return (
    <div>
      <Field
        label="Tagar (opsional)"
        placeholder="Ketik tagar lalu tekan Enter, mis. jalan_rusak"
        value={text}
        onChange={e => { setText(e.target.value); setWarn('') }}
        onKeyDown={onKeyDown}
        onBlur={() => add(text)}
        error={warn || error}
        hint={`Maksimal ${LIMIT.tags} tagar. Tagar dari Gemini bisa ditambah atau dihapus.`}
      />
      {value.length > 0 && (
        <div className="mt-2 flex flex-wrap gap-1.5">
          {value.map(t => (
            <span key={t} className="inline-flex items-center gap-1 rounded-full bg-brand-50 py-1 pl-3 pr-1 text-[13px] font-semibold text-on-brand-50">
              #{t}
              <button
                type="button"
                onClick={() => onChange(value.filter(x => x !== t))}
                aria-label={`Hapus tagar ${t}`}
                className="flex h-6 w-6 items-center justify-center rounded-full hover:bg-brand/15"
              >
                <X size={13} />
              </button>
            </span>
          ))}
        </div>
      )}
      {rest.length > 0 && value.length < LIMIT.tags && (
        <div className="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-muted">
          <span>Saran:</span>
          {rest.slice(0, 6).map(t => (
            <button
              key={t}
              type="button"
              onMouseDown={e => e.preventDefault()}
              onClick={() => add(t)}
              className="min-h-8 rounded-full border border-line bg-surface px-2.5 py-0.5 text-xs font-medium text-ink transition hover:border-brand hover:text-brand"
            >
              #{t}
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

const EMPTY_PLACE = { latitude: null, longitude: null, location: '' }

function ConvertReportModal({ open, call, onClose, onSuccess }) {
  const { toast } = useApp()
  const [title, setTitle] = useState('')
  const [description, setDescription] = useState('')
  const [tags, setTags] = useState([])
  const [place, setPlace] = useState(EMPTY_PLACE)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    if (!open || !call) return
    setTitle((call.suggestedTitle || '').slice(0, LIMIT.title))
    setDescription((call.summary || '').slice(0, LIMIT.description))
    setTags((call.suggestedTags || []).slice(0, LIMIT.tags))
    setPlace(EMPTY_PLACE)
    setErrors({})
  }, [open, call])

  const submit = async e => {
    e.preventDefault()
    const nextErrors = {}
    if (!title.trim()) nextErrors.title = 'Judul laporan wajib diisi.'
    else if (title.trim().length > LIMIT.title) nextErrors.title = `Judul maksimal ${LIMIT.title} karakter.`
    if (!description.trim()) nextErrors.description = 'Deskripsi laporan wajib diisi.'
    else if (description.trim().length > LIMIT.description) nextErrors.description = `Deskripsi maksimal ${LIMIT.description} karakter.`
    if (place.latitude == null && !place.location.trim()) nextErrors.location = 'Tandai titik di peta atau isi nama jalan/patokan lokasi kerusakan.'
    setErrors(nextErrors)
    if (Object.keys(nextErrors).length) return

    setBusy(true)
    try {
      const created = await createReportFromCall(call.id, {
        title: title.trim(),
        description: description.trim(),
        tags,
        ...place,
      })
      toast(`Laporan ${created.code || `#${created.id}`} berhasil dibuat dan masuk antrean Ditinjau Admin.`)
      await onSuccess(created)
    } catch (err) {
      setErrors(err.fields || {})
      toast(err.message, 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal open={open} title="Jadikan laporan fasilitas" onClose={() => !busy && onClose()}>
      <form onSubmit={submit} className="space-y-3.5">
        <p className="rounded-ctl bg-subtle p-3 text-xs leading-relaxed text-muted">
          Formulir terisi otomatis dari hasil ringkasan Gemini dan dapat Anda ubah sebelum disimpan. Laporan akan langsung masuk ke tahap <b className="font-semibold text-ink">Ditinjau Admin</b> tanpa foto bukti; nomor penelepon tetap tersimpan hanya pada catatan panggilan ini.
        </p>
        <Field
          label="Judul laporan"
          required
          maxLength={LIMIT.title}
          placeholder="Contoh: Lampu jalan padam di Jl. Merdeka"
          value={title}
          onChange={e => setTitle(e.target.value)}
          error={errors.title}
          hint={`${title.length}/${LIMIT.title} karakter`}
        />
        <Field
          label="Deskripsi laporan"
          as="textarea"
          rows={5}
          required
          maxLength={LIMIT.description}
          placeholder="Ringkasan keluhan dan lokasi kerusakan fasilitas umum..."
          value={description}
          onChange={e => setDescription(e.target.value)}
          error={errors.description}
          hint={`${description.length}/${LIMIT.description} karakter`}
        />
        <fieldset className="space-y-2">
          <legend className="text-[13px] font-semibold text-ink">Lokasi kerusakan<span className="ml-0.5 text-rose-600" aria-hidden="true">*</span></legend>
          <p className="text-xs leading-relaxed text-muted">Tandai titiknya di peta. Bila titik persisnya tidak disebut penelepon, cukup isi nama jalan atau patokannya.</p>
          <LocationPicker
            onBehalf
            latitude={place.latitude}
            longitude={place.longitude}
            location={place.location}
            onChange={patch => { setPlace(p => ({ ...p, ...patch })); setErrors(v => ({ ...v, location: undefined, latitude: undefined, longitude: undefined })) }}
            error={errors.location || errors.latitude || errors.longitude}
          />
        </fieldset>
        <CallTagInput value={tags} onChange={setTags} error={errors.tags || errors['tags.0']} />
        <div className="flex justify-end gap-2 pt-2">
          <Button type="button" variant="outline" disabled={busy} onClick={onClose}>Batal</Button>
          <Button type="submit" loading={busy}><FilePlus2 size={16} />Buat laporan</Button>
        </div>
      </form>
    </Modal>
  )
}

const TABS = { calls: '', followUps: 'tindak-lanjut' }
// Ringkasan Gemini berupa poin "- ..." per baris; di daftar ditampilkan sebagai kalimat biasa.
const asSentence = text => text?.replace(/^\s*[-*•]\s+/gm, '').replace(/\s*\n\s*/g, ' ')
const isWaiting = c => c.status === 'pending' || c.status === 'processing'

export function CallFeed() {
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') === TABS.followUps ? TABS.followUps : TABS.calls
  const followUps = useAsync(() => getCallActionItems(), [])
  const left = followUps.data?.filter(i => !i.done).length
  return (
    <>
      <PageHeader
        compact
        title="Hotline pengaduan"
        sub="Telepon warga ditulis dan diringkas otomatis. Anda yang memutuskan mana yang jadi laporan."
        action={<div><Segmented label="Isi halaman hotline" options={[[TABS.calls, 'Panggilan'], [TABS.followUps, left == null ? 'Tindak lanjut' : `Tindak lanjut (${left})`]]} value={tab} onChange={t => setParams(t ? { tab: t } : {}, { replace: true })} /></div>}
      />
      {tab === TABS.followUps ? <FollowUps state={followUps} /> : <Calls />}
    </>
  )
}

function Calls() {
  const { toast } = useApp()
  const { refreshPending } = useOutletContext()
  const [q, setQ] = useState('')
  const [category, setCategory] = useState('')
  const [status, setStatus] = useState('')
  const [range, setRange] = useState({ from: '', to: '' })
  const [page, setPage] = useState(1)
  const [showFilters, setShowFilters] = useState(false)
  const [busy, setBusy] = useState(null)
  const [converting, setConverting] = useState(null)
  const term = useDebounced(q.trim())
  const { from, to } = validRange(range) ? range : { from: '', to: '' }
  const s = useAsync(() => getCalls({ q: term, category, status, from, to, page }), [term, category, status, from, to, page])
  const activeCount = [category, status, from || to].filter(Boolean).length
  const change = set => v => { set(v); setPage(1) }
  const reset = () => { setCategory(''); setStatus(''); setRange({ from: '', to: '' }); setPage(1) }

  // Selama ada rekaman yang menunggu atau diproses, daftarnya dicek ulang tiap 15 detik.
  const waiting = s.data?.items.some(isWaiting)
  useEffect(() => {
    if (!waiting) return
    const t = setInterval(() => s.reload(true), 15000)
    return () => clearInterval(t)
  }, [waiting, s.reload])

  const run = async (id, fn) => {
    setBusy(id)
    try { await fn() } catch (e) { toast(e.message, 'error') } finally { setBusy(null) }
  }
  // Daftar hanya berisi potongan ringkasan, jadi isi lengkapnya diambil dulu untuk formulir laporan.
  const convert = c => run(c.id, async () => setConverting(await getCall(c.id)))
  const retry = c => run(c.id, async () => { await retryCall(c.id); toast('Panggilan masuk antrean untuk diproses ulang.'); s.reload(true) })

  return (
    <>
      <div className="mb-4 space-y-3">
        <div className="flex gap-2.5">
          <SearchField className="flex-1" placeholder="Cari kata di percakapan, judul, atau ringkasan" value={q} onChange={change(setQ)} />
          <button type="button" onClick={() => setShowFilters(v => !v)} aria-expanded={showFilters} aria-controls="call-filters" className={cx('inline-flex min-h-12 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', showFilters || activeCount ? 'border-brand bg-brand-50 text-brand' : 'border-line bg-surface text-ink hover:border-brand')}>
            <SlidersHorizontal size={16} aria-hidden="true" />Saring{activeCount > 0 && ` (${activeCount})`}
          </button>
        </div>
        {showFilters && (
          <div id="call-filters" className="anim-pop flex flex-wrap items-end gap-3 rounded-card bg-surface p-4 shadow-card">
            <label className="block min-w-[180px] flex-1 text-[13px]"><span className="mb-1 block font-semibold text-ink">Kategori</span>
              <select value={category} onChange={e => change(setCategory)(e.target.value)} className={SELECT}><option value="">Semua kategori</option>{Object.entries(CATEGORY_LABEL).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
            </label>
            <label className="block min-w-[180px] flex-1 text-[13px]"><span className="mb-1 block font-semibold text-ink">Status</span>
              <select value={status} onChange={e => change(setStatus)(e.target.value)} className={SELECT}><option value="">Semua status</option>{Object.entries(CALL_STATUS_LABEL).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
            </label>
            <DateRange value={range} onChange={change(setRange)} />
            {activeCount > 0 && <Button type="button" variant="outline" onClick={reset}>Atur ulang</Button>}
          </div>
        )}
      </div>
      <Async state={s}>{({ items, meta }) => !items.length ? (
        <Empty text={term || activeCount ? 'Tidak ada panggilan hotline yang cocok.' : 'Belum ada panggilan hotline yang tercatat.'} />
      ) : (
        <div className={cx('transition', s.loading && 'opacity-60')}>
          <ul className="divide-y divide-line rounded-card bg-surface px-4 py-1 shadow-card sm:px-5">{items.map(c => (
            <li key={c.id} className="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:gap-5">
              <div className="min-w-0 flex-1 space-y-1">
                <Link to={`/admin/calls/${c.id}`} className="break-words text-base font-bold leading-snug text-ink hover:text-brand">{c.suggestedTitle || (c.phoneNumber ? `Panggilan dari ${c.label}` : c.label)}</Link>
                <p className="line-clamp-2 text-sm leading-relaxed text-on-quiet">{isWaiting(c) ? 'Percakapan sedang ditulis. Halaman ini diperbarui sendiri.' : c.status === 'failed' ? 'Rekaman tidak bisa diproses.' : c.match ? `“${c.match}”` : asSentence(c.excerpt)}</p>
                <p className="flex flex-wrap gap-x-4 gap-y-0.5 text-[13px] text-muted">
                  <span className="font-semibold text-ink">{c.status === 'failed' ? 'Gagal diproses' : CATEGORY_LABEL[c.category] || 'Belum dikategorikan'}</span>
                  <span>{fmtCallTime(c.calledAt)}</span>
                  {c.durationSeconds != null && <span>{fmtLength(c.durationSeconds)}</span>}
                  {c.suggestedTitle && c.phoneNumber && <span>{c.phoneNumber}</span>}
                </p>
              </div>
              <CallAction call={c} busy={busy} onConvert={convert} onRetry={retry} />
            </li>
          ))}</ul>
          <Pager meta={meta} onPage={setPage} unit="panggilan" />
        </div>
      )}</Async>
      <ConvertReportModal open={!!converting} call={converting} onClose={() => setConverting(null)} onSuccess={() => { setConverting(null); s.reload(true); refreshPending() }} />
    </>
  )
}

function CallAction({ call: c, busy, onConvert, onRetry }) {
  if (isWaiting(c)) return <span className="inline-flex shrink-0 items-center gap-2 text-sm font-semibold text-muted"><Clock size={16} aria-hidden="true" />{c.status === 'pending' ? 'Menunggu giliran' : 'Sedang diproses'}</span>
  if (c.reportId) return <Link to={`/admin/reports/${c.reportId}`} className="inline-flex min-h-11 shrink-0 items-center gap-2 self-start text-sm font-bold text-brand hover:underline sm:self-auto"><FileCheck2 size={16} aria-hidden="true" />{c.report?.code || `Laporan #${c.reportId}`}</Link>
  if (c.status === 'failed') return <Button variant="outline" className="shrink-0" loading={busy === c.id} disabled={!!busy} onClick={() => onRetry(c)}><RotateCcw size={16} />Proses ulang</Button>
  if (c.category === 'facility_report') return <Button className="shrink-0" loading={busy === c.id} disabled={!!busy} onClick={() => onConvert(c)}><FilePlus2 size={16} />Jadikan laporan</Button>
  return null
}

// Yang baru dicentang tetap tampil tercoret sampai halaman dibuka lagi, jadi salah centang bisa dibatalkan.
function FollowUps({ state }) {
  const { toast } = useApp()
  const [busy, setBusy] = useState(null)
  const toggle = async item => {
    setBusy(item.id)
    try {
      await setCallActionItemDone(item.id, !item.done)
      state.mutate(list => list.map(x => (x.id === item.id ? { ...x, done: !item.done } : x)))
    } catch (e) { toast(e.message, 'error') } finally { setBusy(null) }
  }
  return (
    <Async state={state}>{items => !items.length ? <Empty text="Semua tindak lanjut hotline sudah selesai." /> : (
      <ul className="divide-y divide-line rounded-card bg-surface px-4 py-1 shadow-card sm:px-5">{items.map(item => (
        <li key={item.id} className="flex items-start gap-3.5 py-4">
          <input id={`item-${item.id}`} type="checkbox" checked={item.done} disabled={busy === item.id} onChange={() => toggle(item)} className="mt-0.5 h-[22px] w-[22px] shrink-0 accent-brand" />
          <div className="min-w-0">
            <label htmlFor={`item-${item.id}`} className={cx('block cursor-pointer break-words text-base font-bold leading-snug', item.done ? 'text-muted line-through' : 'text-ink')}>{item.description}</label>
            {item.call && <Link to={`/admin/calls/${item.call.id}`} className="mt-1 inline-block text-[13px] text-muted hover:text-brand">Dari panggilan {fmtCallTime(item.call.calledAt)}</Link>}
          </div>
        </li>
      ))}</ul>
    )}</Async>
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
  const [convertOpen, setConvertOpen] = useState(false)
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
    return { ...call, actionItems: call.actionItems.map(x => (x.id === item.id ? { ...x, done: updated.done, doneAt: updated.doneAt, doneBy: updated.doneBy } : x)) }
  })

  const destroy = async () => {
    if (await run('delete', () => deleteCall(call.id), 'Panggilan dan rekamannya sudah dihapus permanen.')) nav('/admin/calls')
    setConfirmDelete(false)
  }

  const handleConverted = async created => {
    setConvertOpen(false)
    try {
      const fresh = await getCall(id)
      setCall(fresh)
    } catch {
      setCall(prev => prev ? {
        ...prev,
        reportId: created.id,
        convertedBy: created.convertedBy,
        report: { id: created.id, code: created.code, title: created.title, status: created.status },
      } : prev)
    }
  }

  const canConvert = call && call.status === 'done' && !call.reportId

  return (
    <Async state={{ ...s, data: call ?? s.data }}>{() => call && (
      <>
        <Link to="/admin/calls" className="mb-4 inline-flex items-center gap-1.5 text-sm font-semibold text-muted transition hover:text-brand">
          <ArrowLeft size={15} />Semua panggilan hotline
        </Link>
        <PageHeader
          title={call.suggestedTitle || call.label}
          sub={(
            <span className="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
              <span>{fmtCallTime(call.calledAt)} · {fmtDuration(call.durationSeconds)}</span>
              {call.phoneNumber && (
                <span className="inline-flex items-center gap-1 font-mono">
                  · <Phone size={12} aria-hidden="true" />{call.phoneNumber}
                </span>
              )}
            </span>
          )}
          action={(
            <div className="flex flex-wrap items-center gap-2">
              <CallCategoryBadge category={call.category} />
              <CallStatusBadge status={call.status} />
              {canConvert && (
                <Button onClick={() => setConvertOpen(true)}>
                  <FilePlus2 size={16} />Jadikan Laporan
                </Button>
              )}
            </div>
          )}
        />
        <SuggestedTags tags={call.suggestedTags} />

        {call.reportId && (
          <div className="mt-4 flex flex-col gap-3 rounded-card border border-brand/25 bg-brand-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-2">
                <span className="inline-flex items-center gap-1.5 text-sm font-bold text-on-brand-50">
                  <FileCheck2 size={16} className="text-brand" aria-hidden="true" />
                  Sudah dijadikan laporan
                </span>
                {call.report?.code && <span className="font-mono text-xs text-muted">{call.report.code}</span>}
                {call.report?.status && <StatusBadge status={call.report.status} />}
              </div>
              {call.report?.title && <p className="mt-1 text-sm font-semibold text-ink">{call.report.title}</p>}
              {call.converter?.name && <p className="mt-0.5 text-xs text-muted">Dikonversi oleh {call.converter.name}</p>}
            </div>
            <Link to={`/admin/reports/${call.reportId}`} className="shrink-0">
              <Button className="w-full sm:w-auto">
                Lihat detail laporan <ArrowUpRight size={16} />
              </Button>
            </Link>
          </div>
        )}

        <div className="mt-5 grid gap-5 lg:grid-cols-[1fr_340px]">
          <div className="space-y-5">
            {call.status === 'failed' && (
              <div className="rounded-card border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-[#6B2424] dark:bg-[#3A1515] dark:text-[#FFB4B4]">
                <p>{call.error || 'Pemrosesan rekaman gagal.'}</p>
                <Button variant="danger" className="mt-3" loading={busy === 'retry'} onClick={() => run('retry', () => retryCall(call.id), 'Panggilan masuk antrean untuk diproses ulang.')}>
                  <RotateCcw size={15} />Proses ulang
                </Button>
              </div>
            )}
            {waiting && (
              <p className="rounded-card border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-[#6B4E16] dark:bg-[#3A2A0C] dark:text-[#FCD58A]">
                Rekaman ini sedang menunggu atau diproses oleh Gemini. Halaman ini diperbarui otomatis setiap 15 detik.
              </p>
            )}

            {call.summary && (
              <Card title="Ringkasan Gemini">
                <p className="whitespace-pre-line text-sm leading-relaxed text-ink">{call.summary}</p>
              </Card>
            )}

            {call.segments.length > 0 && (
              <Card>
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                  <h2 className="text-[15px] font-semibold text-ink">Transkrip percakapan</h2>
                  <Button variant="outline" loading={busy === 'swap'} onClick={() => run('swap', () => swapCallSpeakers(call.id), 'Label pembicara berhasil ditukar.')}>
                    <ArrowLeftRight size={15} />Tukar Petugas &amp; Penelepon
                  </Button>
                </div>
                {call.oneSided && (
                  <p className="mb-3 rounded-ctl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-[#3A2A0C] dark:text-[#FCD58A]">
                    Hanya satu suara yang terekam. Periksa pengaturan perekam pada perangkat hotline.
                  </p>
                )}
                <ol className="space-y-2">
                  {call.segments.map(seg => {
                    const isStaff = seg.speaker === 'petugas'
                    return (
                      <li key={seg.id} className={cx('flex', isStaff ? 'justify-end' : 'justify-start')}>
                        <button
                          type="button"
                          onClick={() => playFrom(seg.startMs)}
                          disabled={!call.audioAvailable}
                          title={call.audioAvailable ? 'Putar rekaman dari bagian ini' : undefined}
                          className={cx(
                            'max-w-[85%] rounded-2xl px-3.5 py-2 text-left text-sm transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-default',
                            isStaff
                              ? 'bg-brand text-white enabled:hover:bg-brand-hover'
                              : 'border border-line bg-surface text-ink enabled:hover:bg-canvas',
                          )}
                        >
                          <span className="block text-xs opacity-75">
                            {isStaff ? 'Petugas' : 'Penelepon'} · {fmtOffset(seg.startMs)}
                          </span>
                          {seg.text}
                        </button>
                      </li>
                    )
                  })}
                </ol>
              </Card>
            )}
          </div>

          <div className="space-y-5">
            {canConvert && (
              <Card title="Konversi ke laporan">
                <p className="mb-3 text-sm text-muted">
                  Buat laporan fasilitas umum dari panggilan ini agar langsung masuk antrean verifikasi Admin.
                </p>
                <Button className="w-full" onClick={() => setConvertOpen(true)}>
                  <FilePlus2 size={16} />Jadikan Laporan
                </Button>
              </Card>
            )}

            <Card title="Rekaman audio">
              {call.audioAvailable
                ? <audio ref={player} src={callAudioUrl(call.id)} controls preload="metadata" crossOrigin="use-credentials" className="w-full" />
                : <p className="text-sm text-muted">{call.audioDeleted ? 'Audio sudah dihapus sesuai masa simpan retensi.' : 'Audio belum tersedia.'}</p>}
            </Card>

            {call.actionItems.length > 0 && (
              <Card title="Checklist tindak lanjut">
                <ul className="space-y-2">
                  {call.actionItems.map(item => (
                    <li key={item.id}>
                      <label className="flex items-start gap-2.5 text-sm">
                        <input
                          type="checkbox"
                          checked={item.done}
                          disabled={busy === `item-${item.id}`}
                          onChange={() => toggleItem(item)}
                          className="mt-0.5 h-4 w-4 accent-brand"
                        />
                        <span>
                          <span className={item.done ? 'text-muted line-through' : 'text-ink'}>{item.description}</span>
                          {item.done && item.doneBy && <span className="block text-xs text-muted">Selesai oleh {item.doneBy}, {fmtCallTime(item.doneAt)}</span>}
                        </span>
                      </label>
                    </li>
                  ))}
                </ul>
              </Card>
            )}

            <Card title="Hapus permanen">
              <p className="mb-3 text-sm text-muted">
                Rekaman di Google Drive, salinan di Gemini, transkrip, ringkasan, dan daftar tindak lanjutnya ikut terhapus.{call.reportId ? ' Laporan yang sudah dibuat dari panggilan ini tidak ikut terhapus.' : ''}
              </p>
              <Button variant="danger" disabled={call.status === 'processing'} onClick={() => setConfirmDelete(true)}>
                <Trash2 size={15} />Hapus permanen
              </Button>
            </Card>
          </div>
        </div>

        <ConvertReportModal
          open={convertOpen}
          call={call}
          onClose={() => setConvertOpen(false)}
          onSuccess={handleConverted}
        />

        <Modal open={confirmDelete} title="Hapus panggilan ini?" onClose={() => setConfirmDelete(false)}>
          <p className="text-sm text-muted">
            Rekaman di Google Drive, salinan di Gemini, transkrip, ringkasan, dan tindak lanjutnya akan dihapus permanen dan tidak bisa dikembalikan.
          </p>
          <div className="mt-5 flex justify-end gap-2">
            <Button variant="outline" onClick={() => setConfirmDelete(false)}>Batal</Button>
            <Button variant="danger" loading={busy === 'delete'} onClick={destroy}>Hapus permanen</Button>
          </div>
        </Modal>
      </>
    )}</Async>
  )
}
