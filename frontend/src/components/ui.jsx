import { useState, useEffect, useCallback, useRef, useId } from 'react'
import { Link } from 'react-router-dom'
import { Loader2, X, Inbox, AlertTriangle, Search, MapPin, CalendarDays, Clock, Loader, ShieldCheck, BadgeCheck, CalendarCheck, XCircle, Ban, Check, Send, ChevronLeft, ChevronRight, ArrowUpRight, Sparkles, ThumbsUp } from 'lucide-react'
import { CRITICALITY_DOT, CRITICALITY_LABEL, STATUS_LABEL, PIPELINE } from '../constants'

export const cx = (...a) => a.filter(Boolean).join(' ')

export function useAsync(fn, deps = []) {
  const [s, set] = useState({ loading: true, data: null, error: null })
  // Hanya jawaban dari permintaan terakhir yang dipakai; jawaban lama yang datang terlambat
  // (misalnya setelah filter diganti) diabaikan agar tidak menimpa data yang lebih baru.
  const seq = useRef(0)
  const run = useCallback((silent = false) => {
    const id = ++seq.current
    if (!silent) set(p => ({ ...p, loading: true, error: null }))
    fn().then(data => { if (id === seq.current) set({ loading: false, data, error: null }) })
      .catch(e => { if (id === seq.current) set(p => (silent ? p : { loading: false, data: null, error: e.message })) })
  }, deps)
  useEffect(() => { run(false) }, [run])
  const mutate = useCallback(updater => set(p => ({ ...p, data: typeof updater === 'function' ? updater(p.data) : updater })), [])
  return { ...s, reload: run, mutate }
}

// Lebar layar desktop (lg), untuk bagian yang susunannya beda di HP dan tidak boleh dirender dua kali.
export function useWide() {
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

// Nilai yang mengikuti ketikan setelah jeda singkat, supaya pencarian tidak memanggil API tiap huruf.
export function useDebounced(value, ms = 300) {
  const [late, setLate] = useState(value)
  useEffect(() => { const t = setTimeout(() => setLate(value), ms); return () => clearTimeout(t) }, [value, ms])
  return late
}

export function Button({ variant = 'primary', loading, className, children, ...p }) {
  const v = {
    primary: 'bg-brand text-white hover:bg-brand-hover',
    outline: 'border border-brand/30 bg-surface text-ink hover:border-brand hover:bg-brand-50 hover:text-brand',
    danger: 'bg-danger text-white hover:bg-[#9A1515]',
    'danger-outline': 'border border-danger bg-surface text-danger hover:bg-rose-50 dark:hover:bg-[#3A1515]',
  }[variant]
  return <button {...p} disabled={loading || p.disabled} className={cx('inline-flex min-h-11 items-center justify-center gap-2 rounded-full px-5 py-2.5 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50', v, className)}>{loading && <Loader2 className="h-4 w-4 animate-spin" />}{children}</button>
}

export function Field({ label, error, hint, required, icon: Icon, right, as: T = 'input', className, ...p }) {
  return <label className="block text-[13px]"><span className="mb-1.5 block font-semibold text-ink">{label}{required && <span className="ml-0.5 text-rose-600" aria-hidden="true">*</span>}</span><div className="relative">{Icon && <Icon size={16} className={cx('pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2', error ? 'text-danger' : 'text-muted')} />}<T {...p} aria-invalid={!!error} className={cx('min-h-11 w-full rounded-ctl border bg-surface px-3.5 py-2.5 text-base text-ink outline-none transition placeholder:text-slate-400 focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-sm', Icon && 'pl-10', right && 'pr-11', error ? 'border-danger' : 'border-line', className)} />{right && <span className="absolute right-1.5 top-1/2 -translate-y-1/2">{right}</span>}</div>{error ? <span className="mt-1.5 block text-xs font-medium text-danger">{error}</span> : hint && <span className="mt-1.5 block text-xs text-muted">{hint}</span>}</label>
}
export function Modal({ open, title, onClose, children }) {
  useEffect(() => {
    if (!open) return
    const k = e => e.key === 'Escape' && onClose?.()
    window.addEventListener('keydown', k)
    return () => window.removeEventListener('keydown', k)
  }, [open])
  if (!open) return null
  return <div className="anim-fade fixed inset-0 z-50 flex items-end justify-center bg-black/55 backdrop-blur-sm sm:items-center sm:p-4" onClick={onClose}><div role="dialog" aria-modal="true" aria-label={title} className="anim-pop max-h-[90vh] w-full max-w-md overflow-y-auto rounded-t-sheet bg-surface p-5 shadow-pop sm:rounded-sheet sm:p-6" onClick={e => e.stopPropagation()}><div className="mb-4 flex items-center justify-between"><h3 className="text-base font-semibold text-ink">{title}</h3><button onClick={onClose} aria-label="Tutup" className="rounded-lg p-1.5 text-muted hover:bg-canvas"><X size={18} /></button></div>{children}</div></div>
}
// Label tahap netral: tahap dibedakan lewat ikon dan namanya, bukan warna, supaya halaman tidak penuh kombinasi warna.
// Ikonnya sama dengan halaman depan dan login, kecuali Validasi AI (ikon Loader terlihat seperti sedang memuat).
export const StatusBadge = ({ status }) => {
  const Icon = status === 'ai_validation' ? Sparkles : STATUS_ICON[status]
  return <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-surface px-2.5 py-1 text-xs font-bold text-ink ring-1 ring-line">{Icon && <Icon size={13} strokeWidth={2.4} className="shrink-0 text-muted" aria-hidden="true" />}{STATUS_LABEL[status] || status}</span>
}
// Enam ruas tahap laporan dalam satu warna: tahap yang sudah lewat hijau penuh, tahap sekarang hijau muda, sisanya abu-abu.
// Laporan ditolak atau dibatalkan keluar dari alur, jadi semua ruasnya abu-abu.
export function StageBar({ status, className }) {
  const idx = PIPELINE.indexOf(status)
  const finished = status === 'scheduled'
  return <div className={cx('flex gap-1', className)} aria-hidden="true">{PIPELINE.map((s, i) => <span key={s} className={cx('h-1.5 flex-1 rounded-full', i < idx || finished ? 'bg-brand' : i === idx ? 'bg-brand/40' : 'bg-line')} />)}</div>
}
// "Tahap 2 dari 6 · Ditinjau Admin"; withLabel=false hanya "Tahap 2 dari 6". Di luar alur: nama statusnya saja.
export const stageText = (status, withLabel = true) => (PIPELINE.includes(status)
  ? `Tahap ${PIPELINE.indexOf(status) + 1} dari ${PIPELINE.length}${withLabel ? ` · ${STATUS_LABEL[status]}` : ''}`
  : STATUS_LABEL[status] || status)
// Tombol panah bulat di pojok kartu, hanya untuk tautan ke halaman yang benar-benar ada.
export const ArrowLink = ({ to, label, light }) => <Link to={to} aria-label={label} title={label} className={cx('flex h-9 w-9 shrink-0 items-center justify-center rounded-full border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', light ? 'border-transparent bg-surface text-panel hover:bg-brand-50' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand')}><ArrowUpRight size={16} /></Link>
export const Card = ({ title, to, linkLabel, children, className }) => <section className={cx('rounded-card bg-surface p-4 shadow-card sm:p-5', className)}>{title && <div className="mb-4 flex items-center justify-between gap-3"><h2 className="text-[15px] font-semibold text-ink">{title}</h2>{to && <ArrowLink to={to} label={linkLabel || `Buka ${title.toLowerCase()}`} />}</div>}{children}</section>
// compact: di mobile judul sudah tampil di header atas, jadi blok judul halaman disembunyikan (tetap terbaca pembaca layar).
export const PageHeader = ({ title, sub, action, compact }) => <div className="mb-5 flex flex-col gap-4 sm:mb-7 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between"><div><h1 className={cx('text-[24px] font-semibold tracking-tight text-ink sm:text-[34px]', compact && 'max-lg:sr-only')}>{title}</h1>{sub && <p className={cx('max-w-2xl text-sm text-muted', !compact && 'mt-1.5', compact && 'lg:mt-1.5')}>{sub}</p>}</div>{action && <div className="flex flex-wrap gap-2 max-sm:*:block max-sm:*:flex-1 max-sm:[&_button]:w-full">{action}</div>}</div>
// tone mewarnai angka: warning (menunggu), brand (disetujui), danger (ditolak).
const TONE = { warning: 'text-[#B45309] dark:text-[#FCD58A]', brand: 'text-brand', danger: 'text-danger' }
// featured: kartu hijau tua untuk angka utama. to: tombol panah ke daftar yang dirangkum kartu ini.
export const StatCard = ({ icon: I, label, value, alert, tone, featured, to, note }) => (
  <div className={cx('flex flex-col rounded-card p-4 shadow-card sm:p-5', featured ? 'bg-linear-to-br from-brand to-panel text-white' : 'bg-surface')}>
    <div className="flex items-start justify-between gap-2">
      <p className={cx('pt-1.5 text-[13px] font-semibold sm:text-sm', featured ? 'text-white/85' : 'text-ink')}>{label}</p>
      {to ? <ArrowLink to={to} label={`Buka ${label.toLowerCase()}`} light={featured} /> : I && <span className={cx('flex h-9 w-9 shrink-0 items-center justify-center rounded-full', featured ? 'bg-white/15 text-white' : alert ? 'bg-[#FEF3C7] text-[#B45309]' : 'bg-brand-50 text-brand')}><I size={16} /></span>}
    </div>
    <p className={cx('mt-4 text-[34px] font-semibold leading-none tracking-tight tabular-nums sm:text-[42px]', featured ? 'text-white' : TONE[tone || (alert ? 'warning' : '')] || 'text-ink')}>{value}</p>
    {note && <p className={cx('mt-3 text-xs font-medium', featured ? 'text-white/75' : alert ? 'text-[#B45309] dark:text-[#FCD58A]' : 'text-muted')}>{note}</p>}
  </div>
)
export const Empty = ({ text = 'Belum ada data.' }) => <div className="rounded-card bg-surface px-5 py-12 text-center shadow-card"><div className="mx-auto mb-3 flex h-11 w-11 items-center justify-center rounded-full bg-brand-50 text-brand"><Inbox size={22} /></div><p className="text-sm font-medium text-muted">{text}</p></div>
export function Async({ state, children }) {
  if (state.loading && !state.data) return <div className="flex justify-center rounded-card bg-surface py-16 shadow-card" role="status" aria-label="Memuat"><Loader2 className="h-7 w-7 animate-spin text-brand" /></div>
  if (state.error) return <div role="alert" className="rounded-card bg-surface p-6 text-center text-sm text-danger shadow-card ring-1 ring-danger/30"><AlertTriangle className="mx-auto mb-2 h-6 w-6" />{state.error}<div className="mt-3"><Button variant="outline" onClick={state.reload}>Coba lagi</Button></div></div>
  return children(state.data)
}

const CTL = 'min-h-11 w-full rounded-ctl border border-line bg-surface text-base text-ink outline-none transition focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-sm'
export function Filters({ q, setQ, status, setStatus, statuses, placeholder = 'Cari judul laporan...', children }) {
  return <div className="mb-4 flex flex-col gap-2 sm:flex-row sm:gap-2.5"><div className="relative flex-1"><Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"/><input type="search" value={q} onChange={e => setQ(e.target.value)} placeholder={placeholder} aria-label={placeholder} className={cx(CTL, 'py-2.5 pl-10 pr-3')}/></div>{setStatus && <select value={status} onChange={e => setStatus(e.target.value)} aria-label="Saring menurut status" className={cx(CTL, 'px-3 py-2.5 font-medium sm:w-56')}><option value="">Semua status</option>{(statuses || Object.keys(STATUS_LABEL)).map(s => <option key={s} value={s}>{STATUS_LABEL[s]}</option>)}</select>}{children}</div>
}

export function SearchField({ value, onChange, placeholder, className }) {
  return (
    <div className={cx('relative', className)}>
      <Search className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" aria-hidden="true" />
      <input type="search" value={value} onChange={e => onChange(e.target.value)} maxLength={100} placeholder={placeholder} aria-label={placeholder} className="min-h-12 w-full rounded-full border border-line bg-surface py-2.5 pl-11 pr-4 text-base text-ink outline-none transition focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-[15px]" />
    </div>
  )
}
export const chipCls = on => cx('inline-flex min-h-10 shrink-0 items-center rounded-full border px-4 text-sm font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', on ? 'border-ink bg-ink text-canvas' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand')
// options: [nilai, label][]
export function Segmented({ options, value, onChange, label, className }) {
  return (
    <div role="group" aria-label={label} className={cx('flex rounded-full bg-quiet p-1', className)}>
      {options.map(([v, text]) => (
        <button key={v} type="button" aria-pressed={v === value} onClick={() => onChange(v)} className={cx('min-h-10 flex-1 whitespace-nowrap rounded-full px-4 text-sm font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', v === value ? 'bg-surface text-ink shadow-card' : 'text-on-quiet hover:text-ink')}>{text}</button>
      ))}
    </div>
  )
}

// Rentang tanggal "Dari" dan "Sampai" (YYYY-MM-DD). Rentang terbalik tidak dikirim ke backend.
export const validRange = ({ from, to }) => !from || !to || from <= to
export function DateRange({ value, onChange, className }) {
  const field = (key, label, limits) => <label className="min-w-0 flex-1 text-[13px] sm:flex-none"><span className="mb-1 block font-semibold text-ink">{label}</span><input type="date" value={value[key]} {...limits} onChange={e => onChange({ ...value, [key]: e.target.value })} className={cx(CTL, 'px-3')} /></label>
  return <div className={className}>
    <div className="flex flex-wrap items-end gap-2">
      {field('from', 'Dari', { max: value.to || undefined })}
      {field('to', 'Sampai', { min: value.from || undefined })}
      {(value.from || value.to) && <Button type="button" variant="outline" onClick={() => onChange({ from: '', to: '' })}>Semua waktu</Button>}
    </div>
    {!validRange(value) && <p className="mt-1.5 text-xs font-medium text-danger" role="alert">Tanggal "Dari" harus sebelum "Sampai".</p>}
  </div>
}

export const Urgency = ({ level }) => <span className="inline-flex items-center gap-1.5"><span className="h-2 w-2 rounded-full" style={{ background: CRITICALITY_DOT[level] || '#C9D1CC' }} aria-hidden="true" />{level ? `Urgensi ${CRITICALITY_LABEL[level].toLowerCase()}` : 'Urgensi belum dinilai'}</span>
// Urgensi dan jumlah dukungan: dasar urutan antrean Admin dan Pemerintah.
function Priority({ report: r }) {
  return <p className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] font-semibold text-ink">
    <Urgency level={r.criticality} />
    <span className="inline-flex items-center gap-1.5"><ThumbsUp size={13} className="text-muted" aria-hidden="true" />{r.likesCount || 0} dukungan</span>
  </p>
}

// Mobile: tiap laporan satu kartu seperti desain. Desktop (lg): satu panel dengan baris bergaris pemisah.
export function ReportList({ items, base, showAuthor, showPriority }) {
  if (!items.length) return <Empty text="Tidak ada laporan yang cocok." />
  return <div className="space-y-3 lg:space-y-0 lg:overflow-hidden lg:rounded-card lg:bg-surface lg:p-2 lg:shadow-card">{items.map((r, i) => <Link key={r.id} to={`${base}/${r.id}`} className={cx('group block rounded-card bg-surface p-4 shadow-card transition hover:bg-subtle lg:rounded-2xl lg:px-4 lg:py-3.5 lg:shadow-none', i > 0 && 'lg:mt-1')}><div className="flex items-center justify-between gap-3"><p className="truncate font-mono text-xs text-muted">{r.code || `#${r.id}`}</p><StatusBadge status={r.status} /></div><p className="mt-1.5 text-[15px] font-semibold leading-snug text-ink group-hover:text-brand lg:text-sm">{r.title}</p><p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">{r.tags?.length > 0 && <span>{r.tags.map(t => `#${t}`).join(' ')}</span>}{r.location && <span className="inline-flex items-center gap-1"><MapPin size={12} />{r.location}</span>}{showAuthor && r.author && <span>{r.author}</span>}<span className="inline-flex items-center gap-1"><CalendarDays size={12} />{fmtDate(r.date)}</span>{r.schedule && <span className="inline-flex items-center gap-1 font-medium text-brand"><CalendarCheck size={12} />Jadwal: {fmtDate(r.schedule.date)}</span>}</p>{showPriority && <Priority report={r} />}<StatusPipeline report={r} mini /></Link>)}</div>
}
export function SignaturePad({ onChange, label = 'Kotak tanda tangan' }) {
  const [empty, setEmpty] = useState(true)
  const ref = useRef(null)
  const drawing = useRef(false)
  const pos = e => { const c = ref.current, r = c.getBoundingClientRect(); return [((e.clientX - r.left) * c.width) / r.width, ((e.clientY - r.top) * c.height) / r.height] }
  const start = e => { drawing.current = true; setEmpty(false); const g = ref.current.getContext('2d'); g.beginPath(); g.moveTo(...pos(e)); ref.current.setPointerCapture?.(e.pointerId) }
  const move = e => { if (!drawing.current) return; const g = ref.current.getContext('2d'); g.strokeStyle = '#123530'; g.lineWidth = 2.4; g.lineCap = 'round'; g.lineJoin = 'round'; g.lineTo(...pos(e)); g.stroke() }
  const end = () => { if (drawing.current) { drawing.current = false; onChange(ref.current.toDataURL()) } }
  const clear = () => { const c = ref.current; c.getContext('2d').clearRect(0, 0, c.width, c.height); setEmpty(true); onChange(null) }
  return <div><div className="relative"><canvas ref={ref} width={400} height={160} aria-label={label} onPointerDown={start} onPointerMove={move} onPointerUp={end} onPointerLeave={end} className="block w-full touch-none rounded-ctl border border-dashed border-slate-400 bg-[#F6F8F7]"/>{empty && <span className="pointer-events-none absolute inset-x-0 bottom-4 text-center text-[13px] text-[#3F4A44]">Sentuh atau gambar tanda tangan di sini</span>}</div>{!empty && <button type="button" onClick={clear} className="mt-2 min-h-8 text-xs font-semibold text-brand hover:underline">Hapus tanda tangan dan ulangi</button>}</div>
}

export const STATUS_ICON = { ai_validation: Loader, admin_review: Clock, approved: ShieldCheck, forwarded: Send, gov_approved: BadgeCheck, scheduled: CalendarCheck, rejected: XCircle, cancelled: Ban }
// Menerima tanggal saja (YYYY-MM-DD) maupun waktu ISO lengkap dari API.
const toDate = d => new Date(d.length === 10 ? d + 'T00:00:00' : d)
export const fmtDate = d => (d ? toDate(d).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-')
export const fmtDateTime = d => (d ? toDate(d).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-')

// Lama laporan menunggu keputusan. Mulai dua hari, waktunya disorot supaya tidak terlewat.
const waitedHours = since => (since ? Math.max(0, (Date.now() - toDate(since)) / 36e5) : 0)
export const isLate = since => waitedHours(since) >= 48
export const waitText = since => {
  const h = Math.floor(waitedHours(since))
  return h >= 24 ? `${Math.floor(h / 24)} hari` : h >= 1 ? `${h} jam` : 'kurang dari 1 jam'
}

export function Pager({ meta, onPage, unit = 'laporan' }) {
  if (!meta || meta.lastPage <= 1) return null
  return <nav aria-label="Halaman" className="mt-4 flex flex-wrap items-center justify-between gap-3 text-[13px] text-muted">
    <Button variant="outline" disabled={meta.page <= 1} onClick={() => onPage(meta.page - 1)}><ChevronLeft size={15} />Sebelumnya</Button>
    <span>Halaman <b className="text-ink">{meta.page}</b> dari {meta.lastPage} ({meta.total} {unit})</span>
    <Button variant="outline" disabled={meta.page >= meta.lastPage} onClick={() => onPage(meta.page + 1)}>Berikutnya<ChevronRight size={15} /></Button>
  </nav>
}

// Posisi laporan pada alur. mini = garis progres ringkas untuk daftar; tanpa mini = timeline vertikal untuk detail.
export function StatusPipeline({ report: r, mini }) {
  const idx = PIPELINE.indexOf(r.status)
  if (mini) return <div className="mt-3 flex gap-1" aria-hidden="true">{PIPELINE.map((s, i) => <span key={s} className={cx('h-1.5 flex-1 rounded-full lg:h-1', i < idx || r.status === 'scheduled' ? 'bg-brand' : i > idx || idx < 0 ? 'bg-line' : 'bg-brand/40')} />)}</div>
  return <ol>{PIPELINE.map((s, i) => {
    const done = i < idx, cur = i === idx
    const at = [...r.history].reverse().find(h => h.status === s)?.at
    return <li key={s} className="relative flex gap-3 pb-5 last:pb-0">
      {i < PIPELINE.length - 1 && <span className={cx('absolute left-[11px] top-6 -bottom-1 w-0.5', done ? 'bg-brand' : 'bg-line')} />}
      <span className={cx('z-10 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border-2 text-white', done || cur ? 'border-brand bg-brand' : 'border-line bg-surface')}>{(done || cur) && <Check size={12} strokeWidth={3} />}</span>
      <div className="pt-0.5"><p className={cx('text-sm font-semibold', i > idx ? 'text-muted' : 'text-ink')}>{STATUS_LABEL[s]}</p>{at && <p className="text-xs text-muted">{fmtDateTime(at)}</p>}</div>
    </li>
  })}</ol>
}

// Status laporan dikelompokkan menjadi tiga bagian gauge: selesai (hijau tua), masih berjalan, dan berhenti (arsiran).
const GAUGE = [
  ['Terjadwal', ['scheduled'], '#0F3F27'],
  ['Dalam proses', ['ai_validation', 'admin_review', 'approved', 'forwarded', 'gov_approved'], '#1B7A46'],
  ['Ditolak atau batal', ['rejected', 'cancelled'], 'url(#gauge-hatch)'],
]
const ARC = 'M10 58 A50 50 0 0 1 110 58'
export function StatusGauge({ by }) {
  const parts = GAUGE.map(([label, keys, color]) => ({ label, color, n: keys.reduce((s, k) => s + (by[k] || 0), 0) }))
  const total = parts.reduce((s, p) => s + p.n, 0)
  if (!total) return <p className="py-6 text-center text-sm text-muted">Belum ada laporan.</p>
  const pct = Math.round((parts[0].n / total) * 100)
  const gap = parts.filter(p => p.n).length > 1 ? 1.5 : 0
  let acc = 0
  return <div>
    <div className="relative mx-auto w-full max-w-[260px]">
      <svg viewBox="0 0 120 66" className="w-full" role="img" aria-label={`${pct}% laporan sudah terjadwal dari ${total} laporan`}>
        <defs><pattern id="gauge-hatch" width="4" height="4" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="1.6" height="4" fill="#1B7A46" opacity=".55" /></pattern></defs>
        <path d={ARC} pathLength="100" fill="none" stroke="#EDF1EE" strokeWidth="14" />
        {parts.map(p => { if (!p.n) return null; const len = (p.n / total) * 100; const seg = <path key={p.label} d={ARC} pathLength="100" fill="none" stroke={p.color} strokeWidth="14" strokeDasharray={`${Math.max(len - gap, 0.5)} 100`} strokeDashoffset={-acc} />; acc += len; return seg })}
      </svg>
      <div className="absolute inset-x-0 bottom-0 text-center"><p className="text-[34px] font-semibold leading-none tracking-tight tabular-nums text-ink">{pct}%</p><p className="mt-1 text-xs text-muted">laporan terjadwal</p></div>
    </div>
    <ul className="mt-5 flex flex-wrap justify-center gap-x-4 gap-y-2 text-xs">{parts.map(p => <li key={p.label} className="flex items-center gap-1.5 text-muted"><span className={cx('h-3 w-3 rounded-full', p.color.startsWith('url') && 'hatch')} style={p.color.startsWith('url') ? undefined : { background: p.color }} />{p.label}<b className="tabular-nums text-ink">{p.n}</b></li>)}</ul>
  </div>
}

// Kolom berbentuk pil: tag terbanyak hijau pekat dengan angkanya, tag lain berarsir.
export function TagColumns({ items, limit = 7 }) {
  const c = {}
  items.forEach(r => (r.tags || []).forEach(t => { c[t] = (c[t] || 0) + 1 }))
  const rows = Object.entries(c).sort((a, b) => b[1] - a[1]).slice(0, limit)
  if (!rows.length) return <p className="py-4 text-center text-sm text-muted">Belum ada data.</p>
  const max = rows[0][1]
  return <div className="flex h-48 items-end gap-2" role="img" aria-label={`Laporan per tag: ${rows.map(([t, n]) => `#${t} ${n}`).join(', ')}`}>
    {rows.map(([t, n], i) => <div key={t} className="flex h-full min-w-0 flex-1 flex-col items-center gap-2">
      <div className="flex w-full flex-1 items-end justify-center pt-7">
        <div title={`#${t}: ${n} laporan`} className={cx('anim-rise relative w-full max-w-11 rounded-full', i === 0 ? 'bg-brand' : 'hatch')} style={{ height: `${Math.max((n / max) * 100, 14)}%`, animationDelay: `${i * 60}ms` }}>
          {i === 0 && <span className="absolute -top-6 left-1/2 -translate-x-1/2 rounded-full bg-surface px-1.5 py-0.5 text-[10px] font-bold text-brand ring-1 ring-brand/30">{n}</span>}
        </div>
      </div>
      <span className="w-full truncate text-center text-[11px] text-muted">#{t}</span>
    </div>)}
  </div>
}

// Logo Benahi: retakan hijau muda yang berubah menjadi centang putih (rusak, lalu dibenahi).
// Sama dengan public/brand/benahi-mark.svg; ditulis inline supaya tajam di semua ukuran tanpa memuat berkas.
export function BrandMark({ className = 'h-10 w-10', title }) {
  const id = useId()
  return (
    <svg viewBox="0 0 100 100" className={cx('shrink-0', className)} role={title ? 'img' : undefined} aria-label={title} aria-hidden={title ? undefined : true}>
      <defs><clipPath id={id}><rect x="40" y="0" width="60" height="100" /></clipPath></defs>
      <rect width="100" height="100" rx="26" fill="#1B7A46" />
      <g transform="translate(0 4)" fill="none" strokeWidth="9" strokeLinecap="round" strokeLinejoin="round">
        <path d="M19 47 L29 38 L49 62 L80 31" stroke="#7DC49B" />
        <path d="M19 47 L29 38 L49 62 L80 31" stroke="#FFFFFF" clipPath={`url(#${id})`} />
      </g>
    </svg>
  )
}
