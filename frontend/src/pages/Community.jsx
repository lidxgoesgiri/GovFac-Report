import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, BadgeCheck, CalendarCheck, ChevronLeft, ChevronRight, ImageOff, MapPin, PencilLine, ScanSearch, Search, SlidersHorizontal, ThumbsUp, X } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Card, Empty, PageHeader, Pager, StageBar, StatusBadge, StatusPipeline, cx, fmtDate, fmtDateTime, stageText } from '../components/ui'
import { LocationPreviewMap } from '../components/LocationMap'
import { getFeed, getMyReports, getMyStats, getReport, setLike, suggestTags } from '../services'
import { ScheduleChanges } from './ReportDetail'
import { CATEGORIES, CATEGORY_LABEL, CRITICALITY_LABEL, CRITICALITY_STYLE, FEED_STATUSES, GROUP_INFO, PIPELINE, STATUS_LABEL, STEP_NEXT, countGroups } from '../constants'

// Feed Komunitas bergaya postingan: siapa yang melapor, foto, tahap penanganan, lalu tombol dukung.
// Urutan bawaan "Paling didukung", jadi laporan yang paling banyak didukung warga ada di atas.

const initials = name => (name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('')
const rtf = new Intl.RelativeTimeFormat('id', { numeric: 'auto' })
function timeAgo(iso) {
  if (!iso) return ''
  const sec = (new Date(iso).getTime() - Date.now()) / 1000
  const steps = [[60, 'second'], [60, 'minute'], [24, 'hour'], [7, 'day'], [4.35, 'week'], [12, 'month'], [Infinity, 'year']]
  let v = sec
  for (const [size, unit] of steps) {
    if (Math.abs(v) < size) return rtf.format(Math.round(v), unit)
    v /= size
  }
  return ''
}

// Di atas foto chip urgensi selalu putih dengan titik warna, supaya terbaca di foto terang maupun gelap.
const LEVEL_DOT = { high: '#C8372A', medium: '#E09A12', low: '#8A938E' }
function CriticalityChip({ level, className, onPhoto }) {
  if (!level) return null
  const label = `Urgensi ${(CRITICALITY_LABEL[level] || level).toLowerCase()}`
  if (onPhoto) return <span className={cx('inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-xs font-bold text-[#14201A] shadow-card', className)}><span className="h-2 w-2 rounded-full" style={{ background: LEVEL_DOT[level] }} aria-hidden="true" />{label}</span>
  return <span className={cx('inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold', CRITICALITY_STYLE[level], className)}>{label}</span>
}

function Avatar({ name, mine }) {
  return <span className={cx('flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-bold', mine ? 'bg-brand text-white' : 'bg-brand-50 text-brand')} aria-hidden="true">{initials(name)}</span>
}

/** Status dukungan dengan pembaruan optimistis: tampilan berubah dulu, lalu dikoreksi oleh jawaban server. */
function useSupport() {
  const { user, toast } = useApp()
  const [over, setOver] = useState({})
  const [busy, setBusy] = useState({})
  const get = r => over[r.id] ?? { liked: !!r.likedByMe, count: r.likesCount }
  const toggle = async r => {
    const cur = get(r)
    const next = { liked: !cur.liked, count: cur.count + (cur.liked ? -1 : 1) }
    setOver(m => ({ ...m, [r.id]: next }))
    setBusy(m => ({ ...m, [r.id]: true }))
    try {
      const res = await setLike(r.id, next.liked, user)
      setOver(m => ({ ...m, [r.id]: { liked: res.liked, count: res.likesCount } }))
    } catch (e) {
      setOver(m => ({ ...m, [r.id]: cur }))
      toast(e.message || 'Dukungan gagal disimpan. Coba lagi.', 'error')
    } finally {
      setBusy(m => ({ ...m, [r.id]: false }))
    }
  }
  return { get, toggle, busy, reset: () => setOver({}) }
}

// "Dukung" diartikan untuk warga sebagai "saya juga mengalami ini".
function SupportBar({ report, mine, state, busy, onToggle }) {
  return (
    <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
      <button type="button" onClick={onToggle} disabled={busy || mine} aria-pressed={state.liked}
        aria-label={mine ? `Laporan Anda, ${state.count} dukungan` : `${state.liked ? 'Batalkan dukungan' : 'Dukung laporan ini'}, ${state.count} dukungan`}
        title={mine ? 'Laporan sendiri tidak bisa didukung' : undefined}
        className={cx('inline-flex min-h-11 items-center gap-2 rounded-full border-[1.5px] px-5 text-[15px] font-extrabold transition active:scale-[.97] focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60', state.liked ? 'border-brand bg-brand text-white hover:bg-brand-hover' : 'border-brand bg-surface text-brand hover:bg-brand-50')}>
        <ThumbsUp className={cx('h-[18px] w-[18px]', state.liked && 'fill-current')} aria-hidden="true" />{mine ? 'Laporan Anda' : state.liked ? 'Didukung' : 'Dukung'}
      </button>
      <p className="text-sm text-muted">
        {state.count > 0
          ? <><b className="font-bold tabular-nums text-ink">{state.count} warga</b> {mine ? 'mendukung laporan ini' : 'juga mengalami ini'}</>
          : <>Belum ada dukungan{!mine && report.status !== 'scheduled' ? '. Jadilah yang pertama.' : '.'}</>}
      </p>
    </div>
  )
}

function PostHeader({ report, mine, extra }) {
  return (
    <div className="flex items-center gap-3">
      <Avatar name={report.author} mine={mine} />
      <div className="min-w-0 flex-1">
        <p className="truncate text-[15px] font-bold text-ink">{mine ? `${report.author} (Anda)` : report.author || 'Warga'}</p>
        <p className="truncate text-[13px] text-muted"><time dateTime={report.date} title={fmtDateTime(report.date)}>{timeAgo(report.date)}</time>{extra}</p>
      </div>
      <StatusBadge status={report.status} />
    </div>
  )
}

// Kotak tahap di kartu feed: posisi laporan dari 6 tahap dan apa yang terjadi berikutnya.
function StageBox({ report: r, to, state }) {
  const next = r.schedule
    ? <span className="inline-flex items-center gap-1.5 font-semibold text-brand"><CalendarCheck size={14} aria-hidden="true" />Perbaikan dijadwalkan mulai {fmtDate(r.schedule.date)}</span>
    : STEP_NEXT[r.status] ? `Langkah berikutnya: ${STEP_NEXT[r.status]}` : null
  return (
    <Link to={to} state={state} className="block space-y-2.5 rounded-2xl bg-subtle p-3.5 transition hover:bg-brand-50/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">
      <span className="flex items-center justify-between gap-3 text-[13px]"><b className="font-bold text-ink">{stageText(r.status)}</b><span className="shrink-0 font-bold text-brand"><span className="sm:hidden">Lacak</span><span className="hidden sm:inline">Lihat perkembangan</span></span></span>
      <StageBar status={r.status} />
      {next && <span className="block text-[13px] leading-relaxed text-muted">{next}</span>}
    </Link>
  )
}

function FeedCard({ report: r, mine, rank, support }) {
  const st = support.get(r)
  const to = `/user/community/${r.id}`
  const nav = { liked: st.liked }
  return (
    <article className="overflow-hidden rounded-card bg-surface shadow-card" aria-label={r.title}>
      <div className="px-4 py-3.5 sm:px-5"><PostHeader report={r} mine={mine} /></div>
      <Link to={to} state={nav} className="relative block bg-subtle" aria-label={`Buka laporan ${r.title}`}>
        <span className="absolute left-3 top-3 z-10 flex flex-wrap gap-1.5">
          {rank && <span className="rounded-full bg-sun px-2.5 py-1 text-xs font-extrabold text-[#14201A] shadow-card">#{rank} paling didukung</span>}
          <CriticalityChip level={r.criticality} onPhoto />
        </span>
        {r.photos[0]
          ? <img src={r.photos[0].url} alt={`Foto laporan ${r.title}`} width={720} height={450} loading="lazy" className="aspect-[4/3] w-full object-cover sm:aspect-[16/10]" />
          : <span className="flex aspect-[4/3] w-full flex-col items-center justify-center gap-2 text-muted sm:aspect-[16/10]"><ImageOff className="h-7 w-7" aria-hidden="true" /><span className="text-xs">Tanpa foto</span></span>}
      </Link>
      <div className="space-y-3 p-4 sm:p-5">
        <h2 className="text-lg font-extrabold leading-snug tracking-tight text-ink sm:text-xl"><Link to={to} state={nav} className="hover:text-brand">{r.title}</Link></h2>
        {r.location && <p className="flex items-center gap-1.5 text-sm text-muted"><MapPin size={15} className="shrink-0 text-brand" aria-hidden="true" />{r.location}</p>}
        <StageBox report={r} to={to} state={nav} />
        <SupportBar report={r} mine={mine} state={st} busy={support.busy[r.id]} onToggle={() => support.toggle(r)} />
      </div>
    </article>
  )
}

// Kolom kanan (desktop): progres laporan milik sendiri tanpa harus pindah halaman.
// Ikon per arti status; kartu sengaja satu warna supaya halaman tidak penuh kombinasi warna.
const GROUP_ICON = { checking: ScanSearch, approved: BadgeCheck, working: CalendarCheck, fix: PencilLine }

// Kartu jumlah laporan sendiri per arti status (dulu di halaman Ringkasan). Tiap kartu membuka Laporan saya
// yang sudah tersaring. Di HP keempatnya muat satu baris supaya feed tetap terlihat di layar pertama.
function MyReportStats({ user }) {
  const s = useAsync(() => getMyStats(user), [])
  const counts = s.data ? countGroups(s.data.by) : null
  return (
    <section aria-labelledby="my-stats">
      <div className="mb-3 flex items-center justify-between gap-3">
        <h2 id="my-stats" className="text-base font-extrabold text-ink sm:text-lg">Laporan Anda</h2>
        <Link to="/user/reports" className="text-sm font-bold text-brand hover:underline">Lihat semua</Link>
      </div>
      {s.error
        ? <p className="rounded-2xl bg-surface p-4 text-sm text-muted shadow-card">Jumlah laporan Anda belum bisa dimuat. <button type="button" onClick={s.reload} className="font-bold text-brand hover:underline">Coba lagi</button></p>
        : <ul className="grid grid-cols-4 gap-2 sm:gap-3 lg:gap-4">{Object.entries(GROUP_ICON).map(([group, Icon]) => {
          const info = GROUP_INFO[group]
          return (
            <li key={group}>
              <Link to={`/user/reports?arti=${group}`} className="flex h-full flex-col gap-1.5 rounded-2xl bg-surface p-2.5 shadow-card transition max-sm:justify-between hover:ring-2 hover:ring-brand/25 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand sm:gap-2 sm:rounded-card sm:p-5">
                <span className="flex flex-col items-start gap-1 text-[11px] font-bold leading-tight text-ink sm:flex-row sm:items-center sm:gap-2 sm:text-sm"><Icon className="h-3.5 w-3.5 shrink-0 text-muted sm:h-[18px] sm:w-[18px]" strokeWidth={2.2} aria-hidden="true" />{info.label}</span>
                {counts
                  ? <span className="text-2xl font-extrabold leading-none text-ink sm:text-[42px]">{counts[group]}</span>
                  : <span className="block h-6 w-8 animate-pulse rounded-md bg-subtle sm:h-10 sm:w-12" aria-hidden="true" />}
                <span className="hidden text-[13px] leading-snug text-muted sm:block">{info.hint}</span>
              </Link>
            </li>
          )
        })}</ul>}
    </section>
  )
}

function MyReportsRail({ user }) {
  const s = useAsync(() => getMyReports(user, { perPage: 3 }), [])
  return (
    <section className="rounded-card bg-surface p-5 shadow-card" aria-labelledby="rail-mine">
      <div className="mb-3 flex items-center justify-between gap-3"><h2 id="rail-mine" className="text-base font-extrabold text-ink">Perkembangan terbaru</h2><Link to="/user/reports" className="text-sm font-bold text-brand hover:underline">Lihat semua</Link></div>
      {s.loading && !s.data ? <div className="h-24 animate-pulse rounded-2xl bg-subtle" role="status" aria-label="Memuat laporan Anda" />
        : s.error ? <p className="text-sm text-muted">Laporan Anda belum bisa dimuat. <button type="button" onClick={s.reload} className="font-bold text-brand hover:underline">Coba lagi</button></p>
        : !s.data.items.length ? <div className="rounded-2xl bg-subtle p-4 text-sm text-muted">Anda belum mengirim laporan. <Link to="/user/reports/create" className="font-bold text-brand hover:underline">Buat laporan pertama</Link></div>
        : <ul className="space-y-2">{s.data.items.map(r => (
          <li key={r.id}>
            <Link to={`/user/reports/${r.id}`} className="block space-y-2.5 rounded-2xl bg-subtle p-3.5 transition hover:bg-brand-50/70">
              <span className="flex items-start justify-between gap-2"><span className="text-sm font-bold leading-snug text-ink">{r.title}</span><StatusBadge status={r.status} /></span>
              <StageBar status={r.status} />
              <span className="block text-xs text-muted">{r.status === 'rejected' ? 'Buka untuk melihat catatan Admin dan memperbaikinya.' : stageText(r.status, false)}</span>
            </Link>
          </li>
        ))}</ul>}
    </section>
  )
}


const SELECT_CLS = 'min-h-11 w-full rounded-ctl border border-line bg-surface px-3 py-2.5 text-base font-medium text-ink outline-none transition focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-sm'
const chipCls = on => cx('inline-flex min-h-10 shrink-0 items-center rounded-full border px-4 text-sm font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', on ? 'border-ink bg-ink text-canvas' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand')

export function Community() {
  const { user } = useApp()
  const [q, setQ] = useState('')
  const [term, setTerm] = useState('')
  const [status, setStatus] = useState('')
  const [tag, setTag] = useState('')
  const [level, setLevel] = useState('')
  const [sort, setSort] = useState('likes')
  const [page, setPage] = useState(1)
  const [tags, setTags] = useState([])
  const [showFilters, setShowFilters] = useState(false)
  const support = useSupport()
  useEffect(() => { const t = setTimeout(() => { setTerm(q.trim()); setPage(1) }, 300); return () => clearTimeout(t) }, [q])
  useEffect(() => { suggestTags('').then(setTags).catch(() => {}) }, [])
  const s = useAsync(() => getFeed({ q: term, status, tag, criticality: level, sort, page, perPage: 12 }, user), [term, status, tag, level, sort, page])
  useEffect(() => { support.reset() }, [s.data]) // eslint-disable-line react-hooks/exhaustive-deps
  // Tag kategori sudah tampil sebagai chip, jadi hanya tag lain yang dihitung sebagai saringan tambahan.
  const otherTag = tag && !CATEGORY_LABEL[tag] ? tag : ''
  const activeCount = [status, level, otherTag].filter(Boolean).length
  const filtered = Boolean(term || status || level || tag)
  const resetFilters = () => { setStatus(''); setLevel(''); setTag(''); setPage(1) }
  const pickTag = t => { setTag(t); setPage(1) }
  const pickSort = v => { setSort(v); setPage(1) }
  const chips = [
    status && { key: 'status', label: STATUS_LABEL[status] || status, clear: () => { setStatus(''); setPage(1) } },
    level && { key: 'level', label: `Urgensi ${(CRITICALITY_LABEL[level] || level).toLowerCase()}`, clear: () => { setLevel(''); setPage(1) } },
    otherTag && { key: 'tag', label: `#${otherTag}`, clear: () => pickTag('') },
  ].filter(Boolean)
  return (
    <div className="mx-auto grid max-w-[1080px] gap-5 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
      {/* Baris penuh di atas grid: sapaan dan jumlah laporan sendiri, lalu feed dan kolom kanan di bawahnya. */}
      <div className="min-w-0 lg:col-span-2">
        <PageHeader compact title={`Halo, ${user.name.split(' ')[0]}`} sub="Pantau laporan Anda, lalu dukung laporan warga yang juga Anda alami." />
        <MyReportStats user={user} />
      </div>
      <div className="min-w-0">
        <div className="mb-3">
          <h2 className="text-base font-extrabold text-ink sm:text-lg">Laporan warga</h2>
          <p className="mt-0.5 text-sm text-muted">Yang paling banyak didukung tampil paling atas.</p>
        </div>
        <div className="mb-4 space-y-3">
          <div className="flex gap-2">
            <div className="relative flex-1">
              <Search className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" aria-hidden="true" />
              <input type="search" value={q} onChange={e => setQ(e.target.value)} placeholder="Cari jalan, lampu, atau nama tempat" aria-label="Cari laporan warga" className="min-h-12 w-full rounded-full border border-line bg-surface py-2.5 pl-11 pr-4 text-base text-ink outline-none transition focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-[15px]" />
            </div>
            <button type="button" onClick={() => setShowFilters(v => !v)} aria-expanded={showFilters} aria-controls="community-filters"
              className={cx('inline-flex min-h-12 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-bold transition', showFilters || activeCount ? 'border-brand bg-brand-50 text-brand' : 'border-line bg-surface text-ink hover:border-brand')}>
              <SlidersHorizontal size={16} aria-hidden="true" />
              <span>Saring</span>
              {activeCount > 0 && <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1.5 text-[11px] font-bold text-white tabular-nums">{activeCount}</span>}
            </button>
          </div>

          {showFilters && (
            <div id="community-filters" className="anim-pop rounded-card bg-surface p-4 shadow-card">
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <label className="block">
                  <span className="mb-1 block text-xs font-bold text-muted">Status</span>
                  <select value={status} onChange={e => { setStatus(e.target.value); setPage(1) }} className={SELECT_CLS}>
                    <option value="">Semua status</option>
                    {FEED_STATUSES.map(k => <option key={k} value={k}>{STATUS_LABEL[k]}</option>)}
                  </select>
                </label>
                <label className="block">
                  <span className="mb-1 block text-xs font-bold text-muted">Tingkat urgensi</span>
                  <select value={level} onChange={e => { setLevel(e.target.value); setPage(1) }} className={SELECT_CLS}>
                    <option value="">Semua urgensi</option>
                    {['high', 'medium', 'low'].map(k => <option key={k} value={k}>Urgensi {CRITICALITY_LABEL[k].toLowerCase()}</option>)}
                  </select>
                </label>
                <label className="block">
                  <span className="mb-1 block text-xs font-bold text-muted">Tag lain</span>
                  <select value={tag} onChange={e => pickTag(e.target.value)} className={SELECT_CLS}>
                    <option value="">Semua tag</option>
                    {tags.map(t => <option key={t} value={t}>{CATEGORY_LABEL[t] ? `${CATEGORY_LABEL[t]} (#${t})` : `#${t}`}</option>)}
                  </select>
                </label>
                <label className="block sm:hidden">
                  <span className="mb-1 block text-xs font-bold text-muted">Urutkan</span>
                  <select value={sort} onChange={e => pickSort(e.target.value)} className={SELECT_CLS}>
                    <option value="likes">Paling didukung</option>
                    <option value="newest">Terbaru</option>
                  </select>
                </label>
              </div>
              <div className="mt-3 flex items-center justify-between gap-2 border-t border-line pt-3">
                {activeCount > 0
                  ? <button type="button" onClick={resetFilters} className="min-h-9 text-xs font-bold text-muted hover:text-ink">Atur ulang</button>
                  : <span className="text-xs text-muted">Pilih saringan laporan</span>}
                <button type="button" onClick={() => setShowFilters(false)} className="min-h-9 rounded-full bg-brand px-4 text-xs font-bold text-white">Selesai</button>
              </div>
            </div>
          )}

          <div className="no-scrollbar -mx-4 flex items-center gap-2 overflow-x-auto px-4 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0">
            <div role="group" aria-label="Urutkan" className="hidden shrink-0 rounded-full bg-quiet p-1 sm:flex">
              {[['likes', 'Paling didukung'], ['newest', 'Terbaru']].map(([v, label]) => (
                <button key={v} type="button" aria-pressed={sort === v} onClick={() => pickSort(v)} className={cx('min-h-9 rounded-full px-4 text-sm transition', sort === v ? 'bg-surface font-bold text-ink shadow-card' : 'font-semibold text-on-quiet hover:text-ink')}>{label}</button>
              ))}
            </div>
            <div role="group" aria-label="Jenis kerusakan" className="flex gap-2">
              <button type="button" aria-pressed={!tag} onClick={() => pickTag('')} className={chipCls(!tag)}>Semua</button>
              {CATEGORIES.map(c => <button key={c.tag} type="button" aria-pressed={tag === c.tag} onClick={() => pickTag(tag === c.tag ? '' : c.tag)} className={chipCls(tag === c.tag)}>{c.label}</button>)}
            </div>
          </div>

          {chips.length > 0 && (
            <div className="flex flex-wrap items-center gap-1.5">
              {chips.map(c => (
                <button key={c.key} type="button" onClick={c.clear} className="inline-flex min-h-8 items-center gap-1.5 rounded-full bg-brand-50 px-3 py-1 text-xs font-bold text-brand transition hover:bg-brand hover:text-white">
                  <span>{c.label}</span>
                  <X size={12} aria-hidden="true" />
                </button>
              ))}
              {chips.length > 1 && <button type="button" onClick={resetFilters} className="min-h-8 px-2 text-xs font-medium text-muted hover:text-ink">Hapus semua</button>}
            </div>
          )}
        </div>
        <Async state={s}>{({ items, meta }) => (
          !items.length
            ? <Empty text={filtered ? 'Tidak ada laporan yang cocok dengan pencarian atau saringan ini.' : 'Belum ada laporan publik. Laporan muncul di sini setelah lolos validasi AI.'} />
            : <>
              <ul className={cx('space-y-4', s.loading && 'opacity-60')}>{items.map((r, i) => (
                <li key={r.id}>
                  <FeedCard report={r} mine={r.userId === user.id} support={support}
                    rank={sort === 'likes' && page === 1 && i < 3 && support.get(r).count > 0 ? i + 1 : null} />
                </li>
              ))}</ul>
              <Pager meta={meta} onPage={setPage} />
            </>
        )}</Async>
      </div>
      <aside className="hidden space-y-4 lg:sticky lg:top-24 lg:block" aria-label="Informasi untuk Anda">
        <MyReportsRail user={user} />
        <section className="rounded-card bg-brand-50 p-5" aria-labelledby="rail-why">
          <h2 id="rail-why" className="text-base font-extrabold text-on-brand-50">Kenapa perlu mendukung?</h2>
          <p className="mt-2 text-sm leading-relaxed text-on-brand-50">Laporan dengan dukungan terbanyak diperiksa Admin lebih dulu. Satu warga, satu dukungan per laporan.</p>
        </section>
      </aside>
    </div>
  )
}

function Photos({ photos, title }) {
  const [i, setI] = useState(0)
  if (!photos.length) return <div className="flex aspect-[4/3] w-full flex-col items-center justify-center gap-2 bg-subtle text-muted lg:aspect-auto lg:h-full lg:min-h-96"><ImageOff className="h-7 w-7" aria-hidden="true" /><span className="text-xs">Tanpa foto</span></div>
  const n = photos.length
  const nav = 'absolute top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-ink shadow-card transition hover:bg-surface focus:outline-none focus-visible:ring-2 focus-visible:ring-brand'
  return (
    <div className="relative bg-black lg:h-full">
      <img src={photos[i].url} alt={`Foto ${i + 1} dari ${n}, laporan ${title}`} className="aspect-[4/3] w-full object-contain lg:aspect-auto lg:h-full lg:max-h-[640px]" />
      {n > 1 && <>
        <button type="button" onClick={() => setI((i - 1 + n) % n)} aria-label="Foto sebelumnya" className={cx(nav, 'left-3')}><ChevronLeft size={18} /></button>
        <button type="button" onClick={() => setI((i + 1) % n)} aria-label="Foto berikutnya" className={cx(nav, 'right-3')}><ChevronRight size={18} /></button>
        <div className="absolute inset-x-0 bottom-3 flex justify-center gap-1.5" aria-hidden="true">{photos.map((p, k) => <span key={p.id} className={cx('h-1.5 w-1.5 rounded-full', k === i ? 'bg-surface' : 'bg-white/50')} />)}</div>
      </>}
    </div>
  )
}

// Detail satu laporan warga. Status dukungan dibawa dari feed lewat state navigasi; bila halaman
// dibuka langsung, tombol mulai dari "Dukung". Itu aman karena dukungan idempoten di backend.
export function CommunityPost() {
  const { id } = useParams()
  const { user } = useApp()
  const nav = useNavigate()
  const location = useLocation()
  const support = useSupport()
  const s = useAsync(() => getReport(id, user.role), [id])
  return (
    <div className="mx-auto max-w-5xl">
      <button type="button" onClick={() => (location.key !== 'default' ? nav(-1) : nav('/user/community'))} className="mb-4 inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-muted transition hover:text-brand"><ArrowLeft className="h-4 w-4" aria-hidden="true" />Kembali ke Komunitas</button>
      <Async state={s}>{raw => {
        const mine = raw.userId === user.id
        const r = { ...raw, likedByMe: location.state?.liked ?? raw.likedByMe ?? raw.likes?.includes(user.id) ?? false }
        const st = support.get(r)
        return (
          <div className="space-y-4">
            <article className="overflow-hidden rounded-card bg-surface shadow-card lg:grid lg:grid-cols-[1fr_400px]" aria-label={r.title}>
              <div className="lg:hidden p-4 pb-3"><PostHeader report={r} mine={mine} /></div>
              <Photos photos={r.photos} title={r.title} />
              <div className="flex flex-col">
                <div className="hidden border-b border-line p-4 lg:block"><PostHeader report={r} mine={mine} /></div>
                <div className="flex-1 space-y-3 p-4">
                  <CriticalityChip level={r.criticality} />
                  <h1 className="text-lg font-bold leading-snug text-ink">{r.title}</h1>
                  <p className="whitespace-pre-line text-sm leading-relaxed text-ink">{r.description}</p>
                  {r.tags.length > 0 && <p className="text-sm font-medium text-brand">{r.tags.map(t => `#${t}`).join(' ')}</p>}
                  <dl className="grid grid-cols-2 gap-x-4 gap-y-2 rounded-ctl bg-subtle p-3 text-xs">
                    <div><dt className="text-muted">Kode laporan</dt><dd className="mt-0.5 font-mono font-semibold text-ink">{r.code || `#${r.id}`}</dd></div>
                    <div><dt className="text-muted">Dilaporkan</dt><dd className="mt-0.5 font-semibold text-ink">{fmtDate(r.date)}</dd></div>
                    <div><dt className="text-muted">Tingkat urgensi</dt><dd className="mt-0.5 font-semibold text-ink">{r.criticality ? CRITICALITY_LABEL[r.criticality] : 'Belum dinilai'}</dd></div>
                    <div><dt className="text-muted">Tahap</dt><dd className="mt-0.5 font-semibold text-ink">{PIPELINE.includes(r.status) ? `${PIPELINE.indexOf(r.status) + 1} dari ${PIPELINE.length}` : STATUS_LABEL[r.status]}</dd></div>
                  </dl>
                  {r.schedule && (
                    <div className="rounded-ctl border border-brand/30 bg-brand-50 p-3 text-sm">
                      <p className="inline-flex items-center gap-1.5 font-semibold text-brand"><CalendarCheck size={15} aria-hidden="true" />Perbaikan {fmtDate(r.schedule.date)}{r.schedule.endDate && ` s.d. ${fmtDate(r.schedule.endDate)}`}</p>
                      {r.schedule.executor && <p className="mt-1 text-ink">Pelaksana: {r.schedule.executor}</p>}
                      <ScheduleChanges changes={r.schedule.changes} />
                    </div>
                  )}
                  {mine && <Link to={`/user/reports/${r.id}`} className="inline-flex min-h-11 items-center text-sm font-semibold text-brand hover:underline">Kelola laporan Anda</Link>}
                </div>
                <div className="border-t border-line p-4"><SupportBar report={r} mine={mine} state={st} busy={support.busy[r.id]} onToggle={() => support.toggle(r)} /></div>
              </div>
            </article>
            {r.latitude != null && r.longitude != null && (
              <Card title="Lokasi kejadian">
                <LocationPreviewMap latitude={r.latitude} longitude={r.longitude} location={r.location} height="h-52" />
              </Card>
            )}
            <div className="grid gap-4 lg:grid-cols-[340px_1fr]">
            <Card title="Tahap penanganan" className="lg:self-start">
              {PIPELINE.includes(r.status) ? <StatusPipeline report={r} /> : <p className="text-sm text-muted">Laporan berstatus {STATUS_LABEL[r.status] || r.status} dan tidak melanjutkan alur penanganan.</p>}
            </Card>
            <Card title="Perjalanan laporan">
              {!r.history.length ? <p className="text-sm text-muted">Belum ada catatan.</p> : (
                <ol className="space-y-4">{[...r.history].reverse().map((h, k) => (
                  <li key={k} className="flex gap-3 text-sm">
                    <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand" aria-hidden="true" />
                    <div>
                      <p className="font-semibold text-ink">{STATUS_LABEL[h.status] || h.status}</p>
                      {h.note && <p className="text-muted">{h.note}</p>}
                      <p className="mt-0.5 text-xs text-muted">{fmtDateTime(h.at)}{h.actor && `, oleh ${h.actor}`}</p>
                    </div>
                  </li>
                ))}</ol>
              )}
            </Card>
            </div>
          </div>
        )
      }}</Async>
    </div>
  )
}
