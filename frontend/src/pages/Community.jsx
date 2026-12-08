import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, CalendarCheck, ChevronLeft, ChevronRight, ImageOff, ThumbsUp } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Card, Empty, Filters, PageHeader, Pager, StatusBadge, StatusPipeline, cx, fmtDate, fmtDateTime } from '../components/ui'
import { getFeed, getReport, setLike, suggestTags } from '../services'
import { ScheduleChanges } from './ReportDetail'
import { CRITICALITY_LABEL, CRITICALITY_STYLE, PIPELINE, STATUS_LABEL } from '../constants'

// Feed Komunitas bergaya postingan: siapa yang melapor, foto, tombol dukung, lalu keterangan.
// Urutan bawaan "Dukungan terbanyak", jadi laporan yang paling banyak didukung warga ada di atas.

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

function CriticalityChip({ level, className }) {
  if (!level) return null
  return <span className={cx('inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold', CRITICALITY_STYLE[level], className)}>Urgensi {(CRITICALITY_LABEL[level] || level).toLowerCase()}</span>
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

function SupportBar({ report, mine, state, busy, onToggle }) {
  return (
    <div className="flex items-center gap-3">
      <button type="button" onClick={onToggle} disabled={busy || mine} aria-pressed={state.liked}
        aria-label={mine ? `Laporan Anda, ${state.count} dukungan` : `${state.liked ? 'Batalkan dukungan' : 'Dukung laporan ini'}, ${state.count} dukungan`}
        title={mine ? 'Laporan sendiri tidak bisa didukung' : undefined}
        className={cx('inline-flex min-h-11 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition active:scale-[.97] disabled:cursor-not-allowed disabled:opacity-60', state.liked ? 'border-brand bg-brand text-white hover:bg-brand-hover' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand')}>
        <ThumbsUp className={cx('h-4 w-4', state.liked && 'fill-current')} aria-hidden="true" />{state.liked ? 'Didukung' : 'Dukung'}
      </button>
      <p className="text-sm text-ink">
        {state.count > 0 ? <>Didukung <b className="font-bold tabular-nums">{state.count}</b> warga</> : <span className="text-muted">Belum ada dukungan{!mine && report.status !== 'scheduled' ? '. Jadilah yang pertama.' : '.'}</span>}
      </p>
    </div>
  )
}

function PostHeader({ report, mine, extra }) {
  return (
    <div className="flex items-center gap-3">
      <Avatar name={report.author} mine={mine} />
      <div className="min-w-0 flex-1">
        <p className="truncate text-sm font-semibold text-ink">{mine ? `${report.author} (Anda)` : report.author || 'Warga'}</p>
        <p className="truncate text-xs text-muted"><time dateTime={report.date} title={fmtDateTime(report.date)}>{timeAgo(report.date)}</time>{extra}</p>
      </div>
      <StatusBadge status={report.status} />
    </div>
  )
}

export function Community() {
  const { user } = useApp()
  const [q, setQ] = useState('')
  const [term, setTerm] = useState('')
  const [tag, setTag] = useState('')
  const [level, setLevel] = useState('')
  const [sort, setSort] = useState('likes')
  const [page, setPage] = useState(1)
  const [tags, setTags] = useState([])
  const support = useSupport()
  useEffect(() => { const t = setTimeout(() => { setTerm(q.trim()); setPage(1) }, 300); return () => clearTimeout(t) }, [q])
  useEffect(() => { suggestTags('').then(setTags).catch(() => {}) }, [])
  const s = useAsync(() => getFeed({ q: term, tag, criticality: level, sort, page, perPage: 12 }, user), [term, tag, level, sort, page])
  useEffect(() => { support.reset() }, [s.data]) // eslint-disable-line react-hooks/exhaustive-deps
  const filtered = term || tag || level
  return (
    <div className="mx-auto max-w-xl">
      <PageHeader compact title={`Halo, ${user.name.split(' ')[0]}`} sub="Laporan dengan dukungan terbanyak tampil paling atas. Dukung laporan yang juga Anda alami." />
      <Filters q={q} setQ={setQ} placeholder="Cari laporan warga...">
        <select value={tag} onChange={e => { setTag(e.target.value); setPage(1) }} aria-label="Saring menurut tag" className="min-h-11 rounded-ctl border border-line bg-surface px-3 py-2.5 text-sm font-medium text-ink sm:w-40"><option value="">Semua tag</option>{tags.map(t => <option key={t} value={t}>#{t}</option>)}</select>
        <select value={level} onChange={e => { setLevel(e.target.value); setPage(1) }} aria-label="Saring menurut tingkat urgensi" className="min-h-11 rounded-ctl border border-line bg-surface px-3 py-2.5 text-sm font-medium text-ink sm:w-40"><option value="">Semua urgensi</option>{['high', 'medium', 'low'].map(k => <option key={k} value={k}>Urgensi {CRITICALITY_LABEL[k].toLowerCase()}</option>)}</select>
        <select value={sort} onChange={e => { setSort(e.target.value); setPage(1) }} aria-label="Urutkan" className="min-h-11 rounded-ctl border border-line bg-surface px-3 py-2.5 text-sm font-medium text-ink sm:w-48"><option value="likes">Dukungan terbanyak</option><option value="newest">Terbaru</option></select>
      </Filters>
      <Async state={s}>{({ items, meta }) => (
        !items.length
          ? <Empty text={filtered ? 'Tidak ada laporan yang cocok dengan pencarian atau saringan ini.' : 'Belum ada laporan publik. Laporan muncul di sini setelah lolos validasi AI.'} />
          : <>
            <ul className={cx('space-y-4', s.loading && 'opacity-60')}>{items.map((r, i) => {
              const mine = r.userId === user.id
              const st = support.get(r)
              const rank = sort === 'likes' && page === 1 && i < 3 && r.likesCount > 0 ? i + 1 : null
              const to = `/user/community/${r.id}`
              return (
                <li key={r.id}>
                  <article className="overflow-hidden rounded-card bg-surface shadow-card" aria-label={r.title}>
                    <div className="p-4 pb-3"><PostHeader report={r} mine={mine} extra={rank && <span className="font-semibold text-brand">{` · #${rank} paling didukung`}</span>} /></div>
                    <Link to={to} state={{ liked: st.liked }} className="relative block bg-subtle" aria-label={`Buka laporan ${r.title}`}>
                      <CriticalityChip level={r.criticality} className="absolute left-3 top-3 z-10 shadow-card" />
                      {r.photos[0]
                        ? <img src={r.photos[0].url} alt={`Foto laporan ${r.title}`} width={600} height={450} loading="lazy" className="aspect-[4/3] w-full object-cover" />
                        : <div className="flex aspect-[4/3] w-full flex-col items-center justify-center gap-2 text-muted"><ImageOff className="h-7 w-7" aria-hidden="true" /><span className="text-xs">Tanpa foto</span></div>}
                    </Link>
                    <div className="space-y-2.5 p-4">
                      <SupportBar report={r} mine={mine} state={st} busy={support.busy[r.id]} onToggle={() => support.toggle(r)} />
                      <p className="text-sm leading-relaxed text-ink"><b className="font-semibold">{mine ? 'Anda' : r.author}</b> {r.title}</p>
                      {r.tags.length > 0 && <p className="text-sm font-medium text-brand">{r.tags.map(t => `#${t}`).join(' ')}</p>}
                      {r.schedule && <p className="inline-flex items-center gap-1.5 text-xs font-semibold text-brand"><CalendarCheck size={13} aria-hidden="true" />Perbaikan dijadwalkan mulai {fmtDate(r.schedule.date)}</p>}
                      <Link to={to} state={{ liked: st.liked }} className="block text-sm font-medium text-muted hover:text-brand">Lihat detail laporan</Link>
                    </div>
                  </article>
                </li>
              )
            })}</ul>
            <Pager meta={meta} onPage={setPage} />
          </>
      )}</Async>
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
