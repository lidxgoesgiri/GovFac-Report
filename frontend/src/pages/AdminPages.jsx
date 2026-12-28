import { useEffect, useState } from 'react'
import { Link, useOutletContext, useSearchParams } from 'react-router-dom'
import { ArrowRight, CalendarDays, Check, ChevronDown, ChevronRight, CircleCheck, CircleX, ImageOff, Landmark, MailCheck, Send, ShieldCheck, UserPlus } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, useDebounced, useWide, Async, Button, Card, DateRange, Empty, Field, PageHeader, Pager, SearchField, Segmented, Urgency, chipCls, cx, fmtDate, isLate, validRange, waitText } from '../components/ui'
import ReviewPanel from '../components/ReviewPanel'
import { createStaffAccount, forwardReport, getAdminHistory, getAdminQueue, getAdminStats, getCallActionItems } from '../services'
import { REASON_LABEL, ROLE_LABEL, STATUS_LABEL } from '../constants'

const reviewLink = id => `/admin/reports?laporan=${id}`

function Thumb({ report: r, className }) {
  const cls = cx('shrink-0 rounded-ctl', className)
  return r.photos[0]
    ? <img src={r.photos[0].url} alt="" loading="lazy" className={cx(cls, 'object-cover')} />
    : <span className={cx(cls, 'flex items-center justify-center bg-subtle text-muted')}><ImageOff size={18} aria-hidden="true" /></span>
}

// Backend membaca from dan to sebagai hari UTC, jadi awal rentangnya juga dihitung dalam UTC.
const lastDays = n => new Date(Date.now() - (n - 1) * 864e5).toISOString().slice(0, 10)
const NO_RANGE = { from: '', to: '' }
function usePeriod(initial) {
  const [key, setKey] = useState(initial)
  const [custom, setCustom] = useState(NO_RANGE)
  const { from, to } = key === 'pilih' ? (validRange(custom) ? custom : NO_RANGE) : { from: key === 'semua' ? '' : lastDays(Number(key)), to: '' }
  return { key, setKey, custom, setCustom, from, to }
}

export function AdminDashboard() {
  const s = useAsync(() => getAdminQueue(), [])
  return (
    <Async state={s}>{({ items, meta }) => {
      const [first, ...rest] = items
      // Antrean diurutkan dari dukungan, jadi yang paling lama menunggu baru pasti bila semuanya sudah termuat.
      const oldest = items.length === meta.total ? items.map(r => r.waitingSince).filter(Boolean).sort()[0] : null
      return (
        <>
          <PageHeader title={meta.total ? `${meta.total} laporan menunggu keputusan Anda` : 'Semua laporan sudah ditinjau'}
            sub={!meta.total ? 'Laporan baru muncul di sini setelah lolos pemeriksaan AI.' : oldest ? `Yang paling lama sudah menunggu ${waitText(oldest)}.` : 'Diurutkan dari dukungan terbanyak, lalu yang paling lama menunggu.'}
            action={first && <Link to="/admin/reports"><Button className="min-h-12 text-[15px]">Mulai meninjau<ArrowRight size={17} /></Button></Link>} />
          <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
            <section aria-labelledby="dash-queue" className="rounded-card bg-surface p-4 shadow-card sm:p-5">
              <div className="mb-4 flex items-center justify-between gap-3"><h2 id="dash-queue" className="text-lg font-extrabold text-ink">Perlu ditinjau</h2>{first && <Link to="/admin/reports" className="text-sm font-bold text-brand hover:underline">Lihat semua</Link>}</div>
              {!first ? <p className="py-8 text-center text-sm text-muted">Tidak ada laporan yang menunggu.</p> : (
                <>
                  <Link to={reviewLink(first.id)} className="group flex flex-col gap-4 rounded-2xl bg-subtle p-3.5 transition hover:bg-brand-50/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand sm:flex-row">
                    <Thumb report={first} className="h-44 w-full sm:w-2/5" />
                    <span className="flex min-w-0 flex-1 flex-col gap-2 py-1">
                      {first.waitingSince && <span className={cx('self-start rounded-full px-2.5 py-1 text-xs font-bold', isLate(first.waitingSince) ? 'bg-sun-50 text-on-sun-50' : 'bg-surface text-muted')}>Menunggu {waitText(first.waitingSince)}</span>}
                      <span className="text-lg font-extrabold leading-snug tracking-tight text-ink group-hover:text-brand sm:text-xl">{first.title}</span>
                      <span className="text-sm text-muted">Dilaporkan {[first.author, fmtDate(first.date)].filter(Boolean).join(', ')}</span>
                      <span className="mt-auto flex flex-wrap gap-x-4 gap-y-1 text-sm font-semibold text-ink"><Urgency level={first.criticality} /><span>{first.likesCount} dukungan</span></span>
                    </span>
                  </Link>
                  <ul className="mt-3 space-y-1">{rest.slice(0, 4).map(r => (
                    <li key={r.id}>
                      <Link to={reviewLink(r.id)} className="group flex items-center gap-3.5 rounded-2xl px-2 py-2.5 transition hover:bg-subtle focus:outline-none focus-visible:ring-2 focus-visible:ring-brand sm:px-3.5">
                        <Thumb report={r} className="h-14 w-[68px]" />
                        <span className="min-w-0 flex-1">
                          <span className="block text-[15px] font-bold leading-snug text-ink group-hover:text-brand">{r.title}</span>
                          <span className="mt-1 flex flex-wrap gap-x-3.5 gap-y-0.5 text-[13px] text-muted"><Urgency level={r.criticality} /><span>{r.likesCount} dukungan</span>{r.waitingSince && <span className={cx(isLate(r.waitingSince) && 'font-semibold text-on-sun-50')}>Menunggu {waitText(r.waitingSince)}</span>}</span>
                        </span>
                        <ChevronRight size={18} className="shrink-0 text-muted" aria-hidden="true" />
                      </Link>
                    </li>
                  ))}</ul>
                </>
              )}
            </section>
            <div className="space-y-4"><ReviewResults /><HotlineFollowUps /></div>
          </div>
        </>
      )
    }}</Async>
  )
}

// Rentang waktu hanya berlaku untuk hasil keputusan (PBI-13), karena jumlah antrean selalu keadaan saat ini.
function ReviewResults() {
  const p = usePeriod('7')
  const s = useAsync(() => getAdminStats({ from: p.from, to: p.to }), [p.from, p.to])
  return (
    <section aria-labelledby="dash-results" className="rounded-card bg-surface p-4 shadow-card sm:p-5">
      <h2 id="dash-results" className="mb-4 text-lg font-extrabold text-ink">Hasil peninjauan</h2>
      <Segmented label="Rentang waktu" options={[['7', '7 hari'], ['30', '30 hari'], ['semua', 'Semua']]} value={p.key} onChange={p.setKey} />
      {p.key === 'pilih'
        ? <DateRange className="mt-3" value={p.custom} onChange={p.setCustom} />
        : <button type="button" onClick={() => p.setKey('pilih')} className="mt-1 inline-flex min-h-11 items-center gap-2 text-sm font-bold text-brand hover:underline"><CalendarDays size={16} aria-hidden="true" />Pilih tanggal sendiri</button>}
      <Async state={s}>{st => {
        const max = Math.max(1, ...Object.values(st.byReason))
        return (
          <div className={cx('mt-3 transition', s.loading && 'opacity-60')}>
            <dl className="grid grid-cols-3 gap-2">{[['Masuk', st.submitted], ['Disetujui', st.approved], ['Ditolak', st.rejected]].map(([label, n]) => (
              <div key={label} className="flex flex-col-reverse justify-end gap-1.5"><dt className="text-[13px] text-muted">{label}</dt><dd className="text-[34px] font-extrabold leading-none tracking-tight tabular-nums text-ink">{n}</dd></div>
            ))}</dl>
            <div className="mt-4 border-t border-line pt-4">
              <h3 className="mb-3 text-sm font-bold text-ink">Alasan penolakan</h3>
              {!st.rejected ? <p className="text-sm text-muted">Tidak ada penolakan di rentang ini.</p> : (
                <ul className="space-y-3">{Object.entries(REASON_LABEL).map(([k, label]) => (
                  <li key={k} className="text-sm">
                    <div className="flex justify-between gap-3 text-ink"><span>{label}</span><b className="font-bold tabular-nums">{st.byReason[k] || 0}</b></div>
                    <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-quiet"><div className="h-full rounded-full bg-brand" style={{ width: `${((st.byReason[k] || 0) / max) * 100}%` }} /></div>
                  </li>
                ))}</ul>
              )}
            </div>
          </div>
        )
      }}</Async>
    </section>
  )
}

function HotlineFollowUps() {
  const s = useAsync(() => getCallActionItems(), [])
  return (
    <section aria-labelledby="dash-hotline" className="rounded-card bg-surface p-4 shadow-card sm:p-5">
      <div className="mb-3 flex items-center justify-between gap-3"><h2 id="dash-hotline" className="text-lg font-extrabold text-ink">Janji dari hotline</h2><Link to="/admin/calls?tab=tindak-lanjut" className="text-sm font-bold text-brand hover:underline">Buka hotline</Link></div>
      {s.error
        ? <p className="text-sm text-muted">Tindak lanjut belum bisa dimuat. <button type="button" onClick={() => s.reload()} className="font-bold text-brand hover:underline">Coba lagi</button></p>
        : !s.data ? <div className="h-10 animate-pulse rounded-ctl bg-subtle" role="status" aria-label="Memuat tindak lanjut" />
          : !s.data.length ? <p className="text-sm text-muted">Semua tindak lanjut sudah selesai.</p>
            : <p className="text-sm leading-relaxed text-muted"><b className="font-bold text-ink">{s.data.length} tindak lanjut</b> belum selesai. Terbaru: {s.data[0].description}</p>}
    </section>
  )
}

// Meninjau tanpa pindah halaman: daftar di kiri, laporan terpilih di kanan. Di HP keduanya bergantian.
// Laporan terpilih disimpan di URL (?laporan=ID), jadi bisa ditautkan dan tombol kembali di HP tetap berfungsi.
export function AdminReports() {
  const { refreshPending } = useOutletContext()
  const [params, setParams] = useSearchParams()
  const wide = useWide()
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const term = useDebounced(q.trim())
  const s = useAsync(() => getAdminQueue({ q: term, page }), [term, page])
  const items = s.data?.items || []
  const meta = s.data?.meta
  const picked = Number(params.get('laporan')) || null
  const current = picked ?? (wide ? items[0]?.id ?? null : null)
  const at = items.findIndex(r => r.id === current)
  const position = at >= 0 ? `Laporan ${(meta.page - 1) * meta.perPage + at + 1} dari ${meta.total}` : null

  // Laporan terakhir di halaman ini sudah diputuskan: mundur ke halaman sebelumnya.
  useEffect(() => { if (!s.loading && meta && !items.length && page > 1) setPage(p => p - 1) }, [s.data, s.loading])

  const pick = id => { setParams({ laporan: id }, { replace: wide }); if (!wide) window.scrollTo(0, 0) }
  const toList = () => { setParams({}, { replace: true }); window.scrollTo(0, 0) }
  const decided = id => {
    setParams({ laporan: id }, { replace: true })
    s.mutate(d => d && { items: d.items.filter(r => r.id !== id), meta: { ...d.meta, total: Math.max(0, d.meta.total - 1) } })
    s.reload(true)
    refreshPending()
  }

  const panel = current && <ReviewPanel key={current} id={current} position={position} onBack={toList} onDecided={decided} onNext={toList} />
  if (panel && !wide) return panel
  return (
    <>
      <PageHeader compact title="Laporan masuk" sub="Diurutkan dari dukungan terbanyak, lalu yang paling lama menunggu." />
      <div className={cx('grid gap-4 lg:items-start', panel && 'lg:grid-cols-[minmax(300px,36%)_minmax(0,1fr)]')}>
        <section aria-label="Antrean laporan" className="min-w-0 space-y-3">
          <SearchField placeholder="Cari judul, isi, atau kode laporan" value={q} onChange={v => { setQ(v); setPage(1) }} />
          <Async state={s}>{() => items.length ? (
            <>
              <p className="px-2 text-[13px] text-muted"><b className="font-bold text-ink">{meta.total} laporan</b> {term ? 'cocok' : 'menunggu keputusan'}</p>
              <ul className="space-y-2">{items.map(r => (
                <li key={r.id}>
                  <button type="button" onClick={() => pick(r.id)} aria-pressed={r.id === current} className={cx('flex w-full gap-3.5 rounded-[20px] border-2 bg-surface p-3 text-left shadow-card transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', r.id === current ? 'border-brand' : 'border-transparent hover:border-brand/30')}>
                    <Thumb report={r} className="h-[76px] w-[76px]" />
                    <span className="min-w-0 flex-1 space-y-1">
                      <span className="block text-[15px] font-bold leading-snug text-ink">{r.title}</span>
                      <span className="flex flex-wrap gap-x-3 gap-y-0.5 text-[13px] text-muted"><Urgency level={r.criticality} /><span>{r.likesCount} dukungan</span></span>
                      {r.waitingSince && <span className={cx('block text-[13px] font-semibold', isLate(r.waitingSince) ? 'text-on-sun-50' : 'text-muted')}>Menunggu {waitText(r.waitingSince)}</span>}
                    </span>
                  </button>
                </li>
              ))}</ul>
              <Pager meta={meta} onPage={p => { setPage(p); toList() }} />
            </>
          ) : term ? <Empty text="Tidak ada laporan di antrean yang cocok." />
            : panel ? <p className="px-2 text-[13px] text-muted">Tidak ada laporan lain yang menunggu.</p>
              : (
                <div className="flex flex-col items-center rounded-card bg-surface px-6 py-16 text-center shadow-card">
                  <span className="flex h-13 w-13 items-center justify-center rounded-full bg-brand-50 text-brand"><Check size={24} aria-hidden="true" /></span>
                  <h2 className="mt-3 text-[22px] font-extrabold text-ink">Semua laporan sudah ditinjau</h2>
                  <p className="mt-1.5 text-[15px] text-muted">Laporan baru muncul di sini setelah lolos pemeriksaan AI.</p>
                  <Link to="/admin/history" className="mt-5"><Button variant="outline">Lihat riwayat keputusan</Button></Link>
                </div>
              )}</Async>
        </section>
        {panel}
      </div>
    </>
  )
}

const PERIODS = [['semua', 'Semua waktu'], ['7', '7 hari terakhir'], ['30', '30 hari terakhir'], ['pilih', 'Pilih tanggal']]
const DECISIONS = [['', 'Semua'], ['approved', 'Disetujui'], ['rejected', 'Ditolak']]

function Decision({ item: d }) {
  const ok = d.decision === 'approved'
  const Icon = ok ? CircleCheck : CircleX
  return <span className={cx('inline-flex items-center gap-1.5 text-sm font-semibold', ok ? 'text-ink' : 'text-danger')}><Icon size={16} className="shrink-0" aria-hidden="true" />{ok ? 'Disetujui' : 'Ditolak'}</span>
}

// Laporan yang disetujui tetapi belum diteruskan bisa langsung dikirim ke Pemerintah dari sini.
function Whereabouts({ item: d, busy, onForward }) {
  if (d.decision === 'approved' && d.report.status === 'approved') return <Button loading={busy === d.report.id} disabled={!!busy} onClick={() => onForward(d.report)} aria-label={`Teruskan ${d.report.title} ke Pemerintah`}><Send size={15} />Teruskan</Button>
  return <span className="text-sm font-semibold text-ink">{d.report.status === 'rejected' ? 'Menunggu pelapor' : STATUS_LABEL[d.report.status] || d.report.status}</span>
}

// Riwayat keputusan Admin (PBI-16, GET /admin/reports/history).
export function AdminHistory() {
  const { toast } = useApp()
  const wide = useWide()
  const [decision, setDecision] = useState('')
  const [page, setPage] = useState(1)
  const [q, setQ] = useState('')
  const [busy, setBusy] = useState(null)
  const p = usePeriod('semua')
  const term = useDebounced(q.trim())
  const s = useAsync(() => getAdminHistory({ q: term, decision, from: p.from, to: p.to, page }), [term, decision, p.from, p.to, page])
  const forward = async report => {
    setBusy(report.id)
    try { await forwardReport(report.id); toast('Laporan terkirim ke Pemerintah.') } catch (e) { toast(e.message, 'error') } finally { setBusy(null); s.reload(true) }
  }
  const head = 'border-b border-line py-3.5 text-[13px] font-semibold text-muted'
  return (
    <>
      <PageHeader compact title="Riwayat keputusan" sub="Laporan yang Anda setujui baru sampai ke Pemerintah setelah diteruskan." />
      <div className="mb-4 space-y-3">
        <div className="flex flex-col gap-2.5 sm:flex-row">
          <SearchField className="flex-1" placeholder="Cari judul, isi, atau kode laporan" value={q} onChange={v => { setQ(v); setPage(1) }} />
          <div className="relative">
            <select aria-label="Rentang waktu" value={p.key} onChange={e => { p.setKey(e.target.value); setPage(1) }} className="min-h-12 w-full appearance-none rounded-full border border-line bg-surface pl-4 pr-11 text-base font-semibold text-ink outline-none focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-[15px]">{PERIODS.map(([v, label]) => <option key={v} value={v}>{label}</option>)}</select>
            <ChevronDown size={16} className="pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-muted" aria-hidden="true" />
          </div>
        </div>
        {p.key === 'pilih' && <DateRange value={p.custom} onChange={v => { p.setCustom(v); setPage(1) }} />}
        <div role="group" aria-label="Saring keputusan" className="flex flex-wrap gap-2">{DECISIONS.map(([v, label]) => <button key={v} type="button" aria-pressed={decision === v} onClick={() => { setDecision(v); setPage(1) }} className={chipCls(decision === v)}>{label}</button>)}</div>
      </div>
      <Async state={s}>{({ items, meta }) => {
        if (!items.length) return <Empty text={term || decision || p.from || p.to ? 'Tidak ada keputusan yang cocok.' : 'Belum ada keputusan yang tercatat.'} />
        return (
          <div className={cx('transition', s.loading && 'opacity-60')}>
            {wide ? (
              <div className="rounded-card bg-surface px-5 py-2 shadow-card">
                <table className="w-full table-fixed text-left">
                  <thead><tr><th scope="col" className={cx(head, 'w-[34%] pr-3')}>Laporan</th><th scope="col" className={cx(head, 'w-[19%] px-3')}>Keputusan</th><th scope="col" className={cx(head, 'px-3')}>Alasan dan catatan</th><th scope="col" className={cx(head, 'w-[19%] pl-3')}>Posisi sekarang</th></tr></thead>
                  <tbody className="divide-y divide-line">{items.map(d => (
                    <tr key={d.id}>
                      <th scope="row" className="py-3.5 pr-3 font-normal"><Link to={`/admin/reports/${d.report.id}`} className="break-words text-[15px] font-bold leading-snug text-ink hover:text-brand">{d.report.title}</Link><p className="mt-0.5 text-[13px] text-muted">{[d.report.code || `#${d.report.id}`, d.report.author].filter(Boolean).join(', ')}</p></th>
                      <td className="px-3 py-3.5"><Decision item={d} /><p className="mt-0.5 text-[13px] text-muted">{[fmtDate(d.at), d.actor].filter(Boolean).join(', ')}</p></td>
                      <td className="break-words px-3 py-3.5 text-sm">{d.reason && <p className="font-semibold text-ink">{REASON_LABEL[d.reason] || d.reason}</p>}<p className="line-clamp-3 text-muted">{d.note}</p></td>
                      <td className="py-3.5 pl-3"><Whereabouts item={d} busy={busy} onForward={forward} /></td>
                    </tr>
                  ))}</tbody>
                </table>
              </div>
            ) : (
              <ul className="space-y-3">{items.map(d => (
                <li key={d.id} className="rounded-card bg-surface p-4 shadow-card">
                  <Decision item={d} />
                  <Link to={`/admin/reports/${d.report.id}`} className="mt-1.5 block text-[15px] font-bold leading-snug text-ink">{d.report.title}</Link>
                  <p className="mt-0.5 text-[13px] text-muted">{[d.report.code || `#${d.report.id}`, d.report.author].filter(Boolean).join(', ')}</p>
                  {(d.reason || d.note) && <p className="mt-2 text-sm text-muted">{d.reason && <b className="font-semibold text-ink">{REASON_LABEL[d.reason] || d.reason}. </b>}{d.note}</p>}
                  <div className="mt-3 flex flex-wrap items-center justify-between gap-3"><p className="text-[13px] text-muted">{[fmtDate(d.at), d.actor].filter(Boolean).join(', ')}</p><Whereabouts item={d} busy={busy} onForward={forward} /></div>
                </li>
              ))}</ul>
            )}
            <Pager meta={meta} onPage={setPage} unit="keputusan" />
          </div>
        )
      }}</Async>
    </>
  )
}

const EMPTY_ACCOUNT = { name: '', email: '', role: 'government', position: '', agency: '' }
const ROLE_CHOICES = [
  ['government', Landmark, 'Mengesahkan laporan dan menjadwalkan perbaikan'],
  ['admin', ShieldCheck, 'Meninjau laporan warga dan mengelola hotline'],
]
const NEXT_STEPS = [
  'Petugas menerima email berisi tautan.',
  'Petugas membuat password sendiri. Anda tidak perlu mengetahuinya.',
  'Tautan berlaku 30 menit. Bila terlewat, petugas memakai "Lupa password" di halaman masuk.',
]

// Akun Admin dan Pemerintah hanya bisa dibuat dari sini (SCRUM-110). Admin tidak pernah melihat atau
// mengisi password: pemilik akun membuatnya sendiri lewat tautan di email.
export function AdminAccounts() {
  const { toast } = useApp()
  const [f, setF] = useState(EMPTY_ACCOUNT)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [created, setCreated] = useState(null)
  const gov = f.role === 'government'
  const set = k => e => { setF(v => ({ ...v, [k]: e.target.value })); setErrors(v => ({ ...v, [k]: undefined })) }

  const submit = async e => {
    e.preventDefault()
    const d = Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.trim()]))
    const err = {}
    if (!d.name) err.name = 'Nama wajib diisi.'
    if (!d.email) err.email = 'Email wajib diisi.'
    if (gov && !d.position) err.position = 'Jabatan wajib diisi.'
    if (gov && !d.agency) err.agency = 'Instansi wajib diisi.'
    setErrors(err)
    if (Object.keys(err).length) return
    setBusy(true)
    try {
      setCreated(await createStaffAccount(d))
      setF(EMPTY_ACCOUNT)
      toast('Akun berhasil dibuat.')
    } catch (x) { setErrors(x.fields || {}); toast(x.message, 'error') } finally { setBusy(false) }
  }

  return (
    <>
      <PageHeader compact title="Buat akun petugas" sub="Hanya untuk Admin dan Pemerintah. Warga mendaftar sendiri lewat halaman Daftar." />
      <div className="grid gap-4 lg:grid-cols-[3fr_2fr] lg:items-start">
        <Card>
          <form onSubmit={submit} noValidate className="space-y-4">
            <fieldset>
              <legend className="mb-2 text-[13px] font-semibold text-ink">Akun ini untuk siapa?</legend>
              <div className="grid gap-2.5 sm:grid-cols-2">{ROLE_CHOICES.map(([value, Icon, hint]) => (
                <label key={value} className={cx('relative cursor-pointer rounded-2xl border-2 p-4 transition has-focus-visible:ring-2 has-focus-visible:ring-brand', f.role === value ? 'border-brand bg-brand-50/50' : 'border-line hover:border-brand/30')}>
                  <input type="radio" name="role" value={value} checked={f.role === value} onChange={set('role')} className="sr-only" />
                  <span className="flex items-center gap-2 text-base font-bold text-ink"><Icon size={18} aria-hidden="true" />{ROLE_LABEL[value]}</span>
                  <span className="mt-1 block text-[13px] leading-snug text-muted">{hint}</span>
                </label>
              ))}</div>
              {errors.role && <p className="mt-1.5 text-xs font-medium text-danger">{errors.role}</p>}
            </fieldset>
            <Field label="Nama lengkap" required maxLength={255} autoComplete="off" value={f.name} error={errors.name} onChange={set('name')} />
            <Field label="Email" type="email" required maxLength={255} autoComplete="off" value={f.email} error={errors.email} onChange={set('email')} hint="Tautan untuk membuat password dikirim ke alamat ini." />
            {gov && <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Jabatan" required maxLength={255} placeholder="Contoh: Kepala Bidang Jalan" value={f.position} error={errors.position} onChange={set('position')} />
              <Field label="Instansi" required maxLength={255} placeholder="Contoh: Dinas PU Bina Marga" value={f.agency} error={errors.agency} onChange={set('agency')} />
            </div>}
            <Button type="submit" loading={busy} className="w-full sm:w-auto"><UserPlus size={16} />Buat akun</Button>
          </form>
        </Card>
        <section className="rounded-card bg-brand-50 p-5 text-on-brand-50 sm:p-6" aria-labelledby="after-create">
          {created && (
            <div role="status" className="mb-5 border-b border-brand/20 pb-5">
              <p className="flex items-center gap-2 text-[15px] font-bold"><MailCheck size={18} className="shrink-0" aria-hidden="true" />Akun {ROLE_LABEL[created.role]} untuk {created.name} sudah dibuat</p>
              <p className="mt-1.5 text-sm leading-relaxed">Minta pemilik akun membuka email di <b className="break-all">{created.email}</b>.</p>
            </div>
          )}
          <h2 id="after-create" className="text-lg font-extrabold">Setelah akun dibuat</h2>
          <ol className="mt-4 space-y-3.5">{NEXT_STEPS.map((step, i) => (
            <li key={step} className="flex gap-3 text-[15px] leading-relaxed"><span className="flex h-[26px] w-[26px] shrink-0 items-center justify-center rounded-full bg-brand text-[13px] font-bold text-white" aria-hidden="true">{i + 1}</span>{step}</li>
          ))}</ol>
        </section>
      </div>
    </>
  )
}
