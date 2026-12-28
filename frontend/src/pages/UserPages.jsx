import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { Camera, Check, CircleAlert, Droplets, Ellipsis, Footprints, ImageOff, Lightbulb, Plus, Route, Search, X } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { useAsync, Async, Button, Empty, Field, PageHeader, Pager, StageBar, StatusBadge, cx, fmtDate, stageText } from '../components/ui'
import { LocationPicker, LocationPreviewMap, fmtCoords } from '../components/LocationMap'
import { createReport, getMyReports, getMyStats, getReport, suggestTags, updateMyReport } from '../services'
import { subscribeUserReports } from '../services/realtime'
import { CATEGORIES, CATEGORY_LABEL, EDITABLE, GROUP_INFO, GROUPS, PIPELINE, REPORT_LIMITS as LIMIT, STATUS_GROUP, countGroups } from '../constants'

const BTN = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-brand px-5 text-sm font-extrabold text-white transition hover:bg-brand-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2'
const BTN_FIX = 'inline-flex min-h-10 items-center justify-center rounded-full bg-danger px-4 text-sm font-extrabold text-white transition hover:bg-[#9A1515] focus:outline-none focus-visible:ring-2 focus-visible:ring-danger focus-visible:ring-offset-2'
// Catatan penolakan terakhir (dari AI atau Admin) ada di riwayat status detail laporan.
const rejectNote = r => [...(r?.history || [])].reverse().find(h => h.status === 'rejected' && h.note)?.note
// Dukungan dihitung dari laporan yang dimuat (maksimal 50 terbaru), karena backend belum punya totalnya.
const sumSupport = items => items.reduce((n, r) => n + (r.likesCount || 0), 0)

function Thumb({ report: r, className }) {
  return r.photos?.[0]
    ? <img src={r.photos[0].url} alt="" loading="lazy" className={cx('shrink-0 rounded-xl bg-subtle object-cover', className)} />
    : <span className={cx('flex shrink-0 items-center justify-center rounded-xl bg-subtle text-muted', className)} aria-hidden="true"><ImageOff size={18} /></span>
}

function StartEmpty() {
  return (
    <div className="rounded-card bg-surface px-6 py-12 text-center shadow-card">
      <span className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-50 text-brand"><Camera size={26} aria-hidden="true" /></span>
      <h2 className="mt-4 text-lg font-extrabold text-ink">Belum ada laporan</h2>
      <p className="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-muted">Melihat fasilitas umum yang rusak? Foto, pilih jenisnya, lalu kirim. Perkembangannya akan muncul di sini.</p>
      <Link to="/user/reports/create" className={cx(BTN, 'mt-5')}><Plus size={17} strokeWidth={2.6} aria-hidden="true" />Buat laporan pertama</Link>
    </div>
  )
}

// ---------- BUAT DAN EDIT LAPORAN (3 langkah) ----------

// Tag: huruf, angka, dan garis bawah saja (sama dengan aturan backend). Spasi diubah menjadi garis bawah.
const cleanTag = v => v.trim().replace(/^#+/, '').replace(/\s+/g, '_').toLowerCase()
const TAG_OK = /^[\p{L}\p{N}_]+$/u

// Tag tambahan di luar jenis kerusakan. max = sisa kuota setelah jenis kerusakan yang dipilih.
function TagInput({ value, onChange, error, max, taken }) {
  const [text, setText] = useState('')
  const [hints, setHints] = useState([])
  const [warn, setWarn] = useState('')

  // Saran tag dari backend (GET /tags?q=), ditunda sebentar agar tidak memanggil API tiap ketikan.
  useEffect(() => {
    const q = cleanTag(text)
    const t = setTimeout(() => { suggestTags(q).then(setHints).catch(() => setHints([])) }, 250)
    return () => clearTimeout(t)
  }, [text])

  const add = raw => {
    const tag = cleanTag(raw)
    if (!tag) return
    if (!TAG_OK.test(tag)) return setWarn('Tag hanya boleh berisi huruf, angka, dan garis bawah.')
    if (tag.length > LIMIT.tagLength) return setWarn(`Tag maksimal ${LIMIT.tagLength} karakter.`)
    if (value.includes(tag) || taken.includes(tag)) return setText('')
    if (value.length >= max) return setWarn(`Total maksimal ${LIMIT.tags} tag, termasuk jenis kerusakan.`)
    onChange([...value, tag]); setText(''); setWarn('')
  }
  const key = e => {
    if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); add(text) }
    if (e.key === 'Backspace' && !text && value.length) onChange(value.slice(0, -1))
  }
  const rest = hints.filter(h => !value.includes(h) && !taken.includes(h) && !CATEGORY_LABEL[h])

  return (
    <div>
      <Field label="Tag lain (opsional)" placeholder="Misalnya nama kampung, lalu tekan Enter" value={text} onChange={e => { setText(e.target.value); setWarn('') }} onKeyDown={key} onBlur={() => add(text)}
        error={warn || error} hint={`Total maksimal ${LIMIT.tags} tag, termasuk jenis kerusakan.`} />
      {value.length > 0 && <div className="mt-2 flex flex-wrap gap-1.5">{value.map(t => (
        <span key={t} className="inline-flex items-center gap-1 rounded-full bg-brand-50 py-1 pl-3 pr-1 text-[13px] font-semibold text-on-brand-50">#{t}
          <button type="button" onClick={() => onChange(value.filter(x => x !== t))} aria-label={`Hapus tag ${t}`} className="flex h-7 w-7 items-center justify-center rounded-full hover:bg-brand/15"><X size={13} /></button>
        </span>
      ))}</div>}
      {rest.length > 0 && value.length < max && <div className="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-muted">Saran:{rest.slice(0, 6).map(t => (
        <button key={t} type="button" onMouseDown={e => e.preventDefault()} onClick={() => add(t)} className="min-h-8 rounded-full border border-line bg-surface px-3 py-1 text-[13px] font-medium text-ink transition hover:border-brand hover:text-brand">#{t}</button>
      ))}</div>}
    </div>
  )
}

// Lucide belum punya ikon jembatan, jadi digambar dengan garis yang sama tebalnya.
function BridgeIcon({ size = 24, className }) {
  return <svg viewBox="0 0 24 24" width={size} height={size} fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true"><path d="M2 17h20M4 17v-5M20 17v-5M2 12c4 0 6-4 10-4s6 4 10 4M8 17v-6.5M12 17V8M16 17v-6.5" /></svg>
}
const CATEGORY_ICON = { jalan_rusak: Route, trotoar: Footprints, penerangan_jalan: Lightbulb, drainase: Droplets, jembatan: BridgeIcon, fasilitas_umum: Ellipsis }
const STEPS = ['Foto', 'Lokasi', 'Ceritakan', 'Kirim']
const TIPS = ['Kerusakan terlihat jelas, tidak terlalu gelap.', 'Ada patokan sekitar, misalnya papan nama atau halte.', 'Hindari memotret wajah orang atau pelat nomor kendaraan.', 'Pakai foto asli. Gambar buatan AI ditolak otomatis.']
const AFTER = ['AI memeriksa foto dan keterangan laporan serta menilai tingkat urgensinya secara otomatis.', 'Admin meninjau, lalu meneruskan laporan yang disetujui ke Pemerintah.', 'Anda mendapat notifikasi saat laporan diputuskan dan saat perbaikan dijadwalkan.']
const STEP_TITLE = 'text-[22px] font-extrabold tracking-tight text-ink sm:text-2xl'

// URL pratinjau dibuat dan dicabut di efek yang sama. Bila dibuat di useMemo, pembersihan efek saat
// komponen dipasang ulang (StrictMode, atau kembali ke langkah sebelumnya) mencabut URL yang masih dipakai.
function useObjectUrls(files) {
  const [urls, setUrls] = useState([])
  useEffect(() => {
    const made = files.map(f => URL.createObjectURL(f))
    setUrls(made)
    return () => made.forEach(u => URL.revokeObjectURL(u))
  }, [files])
  return urls
}

function PhotoStep({ value, onChange, error, editing }) {
  const input = useRef(null)
  const [warn, setWarn] = useState('')
  const previews = useObjectUrls(value)

  const pick = e => {
    const files = [...e.target.files]
    e.target.value = ''
    const ok = files.filter(f => ['image/jpeg', 'image/png'].includes(f.type) && f.size <= LIMIT.photoBytes)
    const next = [...value, ...ok].slice(0, LIMIT.photos)
    setWarn(ok.length < files.length ? 'Sebagian berkas dilewati: hanya JPEG atau PNG, maksimal 5 MB per foto.'
      : value.length + ok.length > LIMIT.photos ? `Maksimal ${LIMIT.photos} foto.` : '')
    onChange(next)
  }

  return (
    <section aria-labelledby="step-photo" className="space-y-4">
      <div>
        <h2 id="step-photo" className={STEP_TITLE}>Foto kerusakannya</h2>
        <p className="mt-1.5 text-[15px] leading-relaxed text-muted">{editing ? 'Foto lama tetap dipakai bila Anda tidak menambah foto baru.' : 'Ambil dari dekat dan dari jauh agar petugas tahu tempatnya.'}</p>
      </div>
      <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
        {previews.map((u, i) => (
          <div key={u} className="relative aspect-[4/3] overflow-hidden rounded-2xl bg-subtle">
            <img src={u} alt={`Pratinjau foto ${i + 1}`} className="h-full w-full object-cover" />
            {i === 0 && <span className="absolute bottom-2 left-2 rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-[#14201A]">Foto utama</span>}
            <button type="button" onClick={() => onChange(value.filter((_, j) => j !== i))} aria-label={`Hapus foto ${i + 1}`} className="absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-full bg-black/70 text-white hover:bg-black"><X size={14} /></button>
          </div>
        ))}
        {value.length < LIMIT.photos && (
          <button type="button" onClick={() => input.current.click()}
            className={cx('flex flex-col items-center justify-center gap-1.5 rounded-2xl border-2 border-dashed bg-surface px-3 text-center transition hover:border-brand hover:bg-brand-50/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', error ? 'border-danger' : 'border-[#B9C3BD] dark:border-line', value.length ? 'aspect-[4/3]' : 'col-span-2 py-10 sm:col-span-3')}>
            <Camera size={28} className="text-brand" aria-hidden="true" />
            <span className="text-sm font-extrabold text-brand">{value.length ? 'Tambah foto' : 'Ambil atau pilih foto'}</span>
            <span className="text-xs text-muted">Kamera atau galeri</span>
          </button>
        )}
      </div>
      <input ref={input} type="file" accept="image/jpeg,image/png" multiple hidden onChange={pick} aria-label="Pilih foto bukti" />
      {warn || error
        ? <p className="text-xs font-medium text-danger" role="alert">{warn || error}</p>
        : <p className="text-xs text-muted">1 sampai {LIMIT.photos} foto, JPEG atau PNG, maksimal 5 MB per foto.</p>}
      <div className="rounded-card bg-surface p-4 shadow-card sm:p-5">
        <h3 className="text-[15px] font-extrabold text-ink">Tips foto yang jelas</h3>
        <ul className="mt-3 space-y-2.5">{TIPS.map(t => (
          <li key={t} className="flex gap-2.5 text-sm leading-relaxed text-muted"><span className="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand"><Check size={12} strokeWidth={3} aria-hidden="true" /></span>{t}</li>
        ))}</ul>
      </div>
    </section>
  )
}

function LocationStep({ f, setF, err, clear, editing }) {
  const update = patch => {
    clear('latitude')
    clear('longitude')
    clear('location')
    setF(p => ({ ...p, ...patch }))
  }
  return (
    <section aria-labelledby="step-location" className="space-y-4">
      <div>
        <h2 id="step-location" className={STEP_TITLE}>Di mana lokasinya?</h2>
        <p className="mt-1.5 text-[15px] leading-relaxed text-muted">
          {editing
            ? 'Tandai atau geser pin di peta bila lokasi perlu diperbarui.'
            : 'Tandai titik persis kerusakan di peta agar petugas mudah menemukannya.'}
        </p>
      </div>
      <LocationPicker
        latitude={f.latitude}
        longitude={f.longitude}
        location={f.location}
        onChange={update}
        error={err.latitude || err.longitude || err.location}
      />
    </section>
  )
}

function StoryStep({ f, setF, err, clear }) {
  const picked = f.tags.filter(t => CATEGORY_LABEL[t])
  const extra = f.tags.filter(t => !CATEGORY_LABEL[t])
  const toggle = t => { clear('tags'); setF(p => ({ ...p, tags: p.tags.includes(t) ? p.tags.filter(x => x !== t) : p.tags.length >= LIMIT.tags ? p.tags : [...p.tags, t] })) }
  const set = k => e => { clear(k); setF(p => ({ ...p, [k]: e.target.value })) }
  return (
    <section aria-labelledby="step-story" className="space-y-5">
      <div>
        <h2 id="step-story" className={STEP_TITLE}>Apa yang rusak?</h2>
        <p className="mt-1.5 text-[15px] leading-relaxed text-muted">Pilih satu atau lebih jenis kerusakan.</p>
      </div>
      <div>
        <div role="group" aria-label="Jenis kerusakan" className="grid grid-cols-3 gap-2 sm:grid-cols-6">
          {CATEGORIES.map(c => {
            const Icon = CATEGORY_ICON[c.tag]
            const on = f.tags.includes(c.tag)
            return (
              <button key={c.tag} type="button" aria-pressed={on} onClick={() => toggle(c.tag)}
                className={cx('relative flex min-h-[84px] flex-col items-center justify-center gap-1.5 rounded-2xl border-2 px-1 text-[13px] font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2', on ? 'border-brand bg-brand-50 text-on-brand-50' : 'border-transparent bg-surface text-ink shadow-card hover:border-brand/40')}>
                {on && <span className="absolute right-1.5 top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-brand text-white"><Check size={12} strokeWidth={3} aria-hidden="true" /></span>}
                <Icon size={24} className={on ? 'text-brand' : 'text-muted'} aria-hidden="true" />{c.label}
              </button>
            )
          })}
        </div>
        {err.tags && <p className="mt-2 text-xs font-medium text-danger" role="alert">{err.tags}</p>}
      </div>
      <Field required label="Judul singkat" maxLength={LIMIT.title} placeholder="Contoh: Jalan berlubang di depan Pasar Wonokromo" value={f.title} onChange={set('title')} error={err.title} hint={`${f.title.length}/${LIMIT.title} karakter`} />
      <Field required label="Keterangan" as="textarea" rows={4} maxLength={LIMIT.description} placeholder="Jelaskan kerusakannya dan patokan terdekat, misalnya nama jalan, gang, atau bangunan." value={f.description} onChange={set('description')} error={err.description} hint={`${f.description.length}/${LIMIT.description} karakter`} />
      <TagInput value={extra} taken={picked} max={LIMIT.tags - picked.length} onChange={ext => { clear('tags'); setF(p => ({ ...p, tags: [...p.tags.filter(t => CATEGORY_LABEL[t]), ...ext] })) }} />
    </section>
  )
}

function ReviewRow({ label, onEdit, children }) {
  return (
    <div className="flex items-start gap-3 px-4 py-3 sm:px-5">
      <div className="min-w-0 flex-1"><dt className="text-xs font-bold text-muted">{label}</dt><dd className="mt-0.5 break-words text-[15px] text-ink">{children}</dd></div>
      <button type="button" onClick={onEdit} aria-label={`Ubah ${label.toLowerCase()}`} className="min-h-9 shrink-0 text-sm font-bold text-brand hover:underline">Ubah</button>
    </div>
  )
}

function ReviewStep({ f, existing, onEdit }) {
  const [preview] = useObjectUrls(f.photos)
  const cover = preview || existing?.photos?.[0]?.url
  return (
    <section aria-labelledby="step-review" className="space-y-4">
      <h2 id="step-review" className={STEP_TITLE}>Periksa sebelum kirim</h2>
      <div className="overflow-hidden rounded-card bg-surface shadow-card">
        {cover && <img src={cover} alt="Foto utama laporan" className="aspect-[16/9] w-full object-cover" />}
        <dl className="divide-y divide-line">
          <ReviewRow label="Foto" onEdit={() => onEdit(0)}>{f.photos.length ? `${f.photos.length} foto baru` : 'Memakai foto lama'}</ReviewRow>
          <ReviewRow label="Lokasi" onEdit={() => onEdit(1)}>
            {f.latitude != null && f.longitude != null ? (
              <div className="space-y-2">
                <div>
                  {f.location && <p className="font-medium text-ink">{f.location}</p>}
                  <p className="font-mono text-xs text-muted">{fmtCoords(f.latitude, f.longitude)}</p>
                </div>
                <LocationPreviewMap latitude={f.latitude} longitude={f.longitude} height="h-36" compact />
              </div>
            ) : (
              <span className="text-muted">Belum ditandai di peta</span>
            )}
          </ReviewRow>
          <ReviewRow label="Judul" onEdit={() => onEdit(2)}>{f.title}</ReviewRow>
          <ReviewRow label="Jenis kerusakan" onEdit={() => onEdit(2)}>{f.tags.map(t => CATEGORY_LABEL[t] || `#${t}`).join(', ')}</ReviewRow>
          <ReviewRow label="Keterangan" onEdit={() => onEdit(2)}><span className="whitespace-pre-line">{f.description}</span></ReviewRow>
        </dl>
      </div>
      <div className="rounded-card bg-surface p-4 shadow-card sm:p-5">
        <h3 className="text-[15px] font-extrabold text-ink">Setelah Anda kirim</h3>
        <ol className="mt-3 space-y-2.5">{AFTER.map((t, i) => (
          <li key={t} className="flex gap-3 text-sm leading-relaxed text-muted"><span className={cx('flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-extrabold', i < 2 ? 'bg-sun-50 text-on-sun-50' : 'bg-brand-50 text-brand')}>{i + 1}</span>{t}</li>
        ))}</ol>
      </div>
    </section>
  )
}

const SUBMITTED = {
  ai_validation: ['Laporan terkirim', 'Laporan Anda sudah diterima dan sedang diperiksa AI. Simpan nomor ini untuk melacaknya.'],
  admin_review: ['Lolos validasi AI', 'Laporan Anda diterima dan menunggu ditinjau Admin.'],
  rejected: ['Validasi AI gagal', 'Laporan ditolak validasi otomatis. Buka laporan untuk membaca alasannya, lalu perbaiki.'],
}

function SubmitDone({ res, edited }) {
  const [title, text] = SUBMITTED[res.status] || SUBMITTED.ai_validation
  const failed = res.status === 'rejected'
  return (
    <div className="mx-auto max-w-md py-8 text-center sm:py-14" role="status">
      <span className={cx('mx-auto flex h-20 w-20 items-center justify-center rounded-full', failed ? 'bg-danger-50 text-on-danger-50' : 'bg-brand text-white')}>
        {failed ? <CircleAlert size={38} aria-hidden="true" /> : <Check size={40} strokeWidth={2.6} aria-hidden="true" />}
      </span>
      <h1 className="mt-5 text-[26px] font-extrabold tracking-tight text-ink">{edited && !failed ? 'Laporan dikirim ulang' : title}</h1>
      <p className="mt-2 text-[15px] leading-relaxed text-muted">{text}</p>
      {res.code && <>
        <p className="mt-5 text-xs font-bold text-muted">Nomor laporan</p>
        <p className="mx-auto mt-1 w-fit rounded-2xl bg-surface px-5 py-2.5 font-mono text-lg font-bold tracking-wide text-ink shadow-card">{res.code}</p>
      </>}
      <div className="mt-7 flex flex-col gap-2">
        <Link to={`/user/reports/${res.id}`} className={BTN}>{failed ? 'Lihat alasannya' : 'Lacak laporan'}</Link>
        <Link to="/user/community" className="inline-flex min-h-11 items-center justify-center text-sm font-bold text-brand hover:underline">Kembali ke Komunitas</Link>
      </div>
    </div>
  )
}

export function ReportForm() {
  const { id } = useParams()
  const { user, toast } = useApp()
  const nav = useNavigate()
  const [f, setF] = useState({ title: '', description: '', latitude: null, longitude: null, location: '', tags: [], photos: [] })
  const [err, setErr] = useState({})
  const [step, setStep] = useState(0)
  const [busy, setBusy] = useState(false)
  const [res, setRes] = useState(null)
  const load = useAsync(() => (id ? getReport(id, user.role) : Promise.resolve(null)), [id])

  useEffect(() => {
    const d = load.data
    if (d) setF({ title: d.title, description: d.description, latitude: d.latitude ?? null, longitude: d.longitude ?? null, location: d.location || '', tags: d.tags, photos: [] })
  }, [load.data])

  if (id && !load.data) return <Async state={load}>{() => null}</Async>
  if (id && !EDITABLE.includes(load.data.status)) return <Empty text="Hanya laporan yang ditolak yang bisa diedit. Laporan ini sudah atau sedang diproses." />
  if (res) return <SubmitDone res={res} edited={!!id} />

  const checkPhotos = () => (!id && !f.photos.length ? { photos: 'Lampirkan minimal 1 foto bukti.' } : {})
  const checkLocation = () => (!id && (f.latitude == null || f.longitude == null) ? { latitude: 'Tandai titik lokasi kerusakan di peta terlebih dahulu.' } : {})
  const checkStory = () => {
    const er = {}
    if (f.title.trim().length < 5) er.title = 'Judul minimal 5 karakter.'
    if (!f.description.trim()) er.description = 'Keterangan wajib diisi.'
    if (!f.tags.length) er.tags = 'Pilih minimal 1 jenis kerusakan.'
    return er
  }
  const errorStep = fields => (fields.photos ? 0 : (fields.latitude || fields.longitude || fields.location) ? 1 : 2)
  const go = to => { setErr({}); setStep(to); window.scrollTo(0, 0) }
  const next = () => {
    const er = step === 0 ? checkPhotos() : step === 1 ? checkLocation() : checkStory()
    setErr(er)
    if (!Object.keys(er).length) go(step + 1)
  }
  const submit = async () => {
    const er = { ...checkPhotos(), ...checkLocation(), ...checkStory() }
    if (Object.keys(er).length) { setErr(er); setStep(errorStep(er)); return }
    setBusy(true)
    try {
      const saved = await (id ? updateMyReport(id, f) : createReport(f, user))
      if (saved.status === 'ai_validation') {
        toast(id ? 'Laporan dikirim ulang. Memantau pemeriksaan AI secara langsung...' : 'Laporan terkirim! Memantau pemeriksaan AI secara langsung...')
        nav(`/user/reports/${saved.id}`, { replace: true })
        return
      }
      setRes(saved)
    }
    catch (x) {
      // Pesan validasi backend datang per field; photos.0 dan tags.1 digabung ke field induknya,
      // lalu formulir kembali ke langkah tempat field itu berada.
      const fields = {}
      Object.entries(x.fields || {}).forEach(([k, v]) => { fields[k.split('.')[0]] ??= v })
      if (Object.keys(fields).length) { setErr(fields); setStep(errorStep(fields)) }
      toast(x.message, 'error')
    } finally { setBusy(false) }
  }
  const note = id ? rejectNote(load.data) : null
  // Pesan galat sebuah isian hilang begitu isian itu diubah.
  const clear = k => setErr(e => (e[k] ? { ...e, [k]: undefined } : e))

  return (
    <div className="mx-auto max-w-2xl">
      <PageHeader compact title={id ? 'Perbaiki laporan' : 'Buat laporan'} sub={id ? 'Perbaiki sesuai catatan, lalu kirim ulang untuk diperiksa kembali.' : 'Empat langkah singkat. Laporan diperiksa AI dulu sebelum ditinjau Admin.'} />
      {note && <p className="mb-5 rounded-card bg-danger-50 p-4 text-sm leading-relaxed text-on-danger-50"><b>Catatan penolakan:</b> {note}</p>}
      <ol aria-label="Langkah" className="mb-6 grid grid-cols-4 gap-2">{STEPS.map((label, i) => (
        <li key={label}>
          <button type="button" disabled={i >= step} onClick={() => go(i)} aria-current={i === step ? 'step' : undefined} className="block w-full text-left disabled:cursor-default">
            <span className={cx('block h-1.5 rounded-full transition', i <= step ? 'bg-brand' : 'bg-line')} />
            <span className={cx('mt-2 block truncate text-[13px] font-bold', i <= step ? 'text-ink' : 'text-muted')}>{i + 1}. {label}</span>
          </button>
        </li>
      ))}</ol>
      <form onSubmit={e => { e.preventDefault(); if (step < 3) next(); else submit() }} noValidate className="space-y-6">
        {step === 0 && <PhotoStep value={f.photos} onChange={photos => { clear('photos'); setF(p => ({ ...p, photos })) }} error={err.photos} editing={!!id} />}
        {step === 1 && <LocationStep f={f} setF={setF} err={err} clear={clear} editing={!!id} />}
        {step === 2 && <StoryStep f={f} setF={setF} err={err} clear={clear} />}
        {step === 3 && <ReviewStep f={f} existing={load.data} onEdit={go} />}
        {/* Di HP dan tablet tombol langkah menempel di atas navigasi bawah supaya selalu terjangkau. */}
        <div className="sticky bottom-24 z-10 -mx-4 flex gap-3 bg-canvas/95 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6 lg:static lg:mx-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none">
          {step === 0
            ? <Button type="button" variant="outline" onClick={() => nav(-1)}>Batal</Button>
            : <Button type="button" variant="outline" onClick={() => go(step - 1)}>Kembali</Button>}
          <Button type="submit" loading={busy} className="flex-1 sm:ml-auto sm:min-w-44 sm:flex-none">{step < 3 ? 'Lanjut' : busy ? 'Mengirim laporan' : id ? 'Kirim ulang laporan' : 'Kirim laporan'}</Button>
        </div>
      </form>
    </div>
  )
}

// ---------- LAPORAN SAYA ----------

const STATUS_NOTE = {
  ai_validation: 'Sedang diperiksa AI.',
  admin_review: 'Menunggu ditinjau Admin.',
  approved: 'Menunggu diteruskan ke Pemerintah.',
  forwarded: 'Menunggu persetujuan Pemerintah.',
  gov_approved: 'Menunggu jadwal perbaikan.',
  scheduled: 'Perbaikan sudah dijadwalkan.',
  cancelled: 'Dibatalkan. Laporan ini tidak diproses lagi.',
}

function MyReportCard({ report: r }) {
  const fix = r.status === 'rejected'
  return (
    <article className="flex h-full flex-col gap-3 rounded-card bg-surface p-3.5 shadow-card sm:p-4">
      <Link to={`/user/reports/${r.id}`} className="group flex gap-3 rounded-2xl focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">
        <Thumb report={r} className="h-16 w-16" />
        <span className="min-w-0 flex-1 space-y-1.5">
          <span className="block text-[15px] font-extrabold leading-snug text-ink group-hover:text-brand">{r.title}</span>
          <span className="block font-mono text-xs text-muted">{r.code || `#${r.id}`} · {fmtDate(r.date)}</span>
          <StatusBadge status={r.status} />
        </span>
      </Link>
      {!fix && <div className="space-y-1.5">
        <StageBar status={r.status} />
        <p className="text-[13px] text-muted">{PIPELINE.includes(r.status) ? `${stageText(r.status, false)}. ` : ''}{STATUS_NOTE[r.status]}</p>
      </div>}
      {fix && (
        <div className="mt-auto rounded-2xl bg-danger-50 p-3.5">
          <p className="text-[13px] leading-relaxed text-on-danger-50">Laporan ini ditolak. Baca catatannya, lalu perbaiki dan kirim ulang.</p>
          <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            <Link to={`/user/reports/${r.id}/edit`} className={BTN_FIX}>Perbaiki laporan</Link>
            <Link to={`/user/reports/${r.id}`} className="inline-flex min-h-10 items-center text-sm font-bold text-on-danger-50 underline-offset-2 hover:underline">Lihat catatan</Link>
          </div>
        </div>
      )}
    </article>
  )
}

export function MyReports() {
  const { user } = useApp()
  const [params, setParams] = useSearchParams()
  const group = GROUPS.includes(params.get('arti')) ? params.get('arti') : ''
  const setGroup = g => setParams(g ? { arti: g } : {}, { replace: true })
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  // Backend hanya bisa menyaring satu status, sedangkan satu arti bisa berisi beberapa status. Jadi daftar
  // diambil per 50 (batas per_page) lalu disaring di sini; jumlah tiap arti diambil dari GET /me/report-stats.
  const s = useAsync(() => Promise.all([getMyStats(user), getMyReports(user, { perPage: 50, page })]), [page])
  useEffect(() => subscribeUserReports(user?.id, {
    onEvent: payload => {
      if (payload?.phase === 'completed') s.reload(true)
    },
  }), [user?.id, s.reload])
  return (
    <>
      <PageHeader compact title="Laporan saya" sub="Pantau setiap laporan yang pernah Anda kirim." />
      <Async state={s}>{([st, { items, meta }]) => {
        if (!st.total) return <StartEmpty />
        const g = countGroups(st.by)
        const term = q.trim().toLowerCase()
        // Laporan yang perlu diperbaiki selalu di atas, karena hanya itu yang menunggu tindakan warga.
        const shown = items
          .filter(r => (!group || STATUS_GROUP[r.status] === group) && (!term || `${r.title} ${r.code || ''}`.toLowerCase().includes(term)))
          .sort((a, b) => (b.status === 'rejected') - (a.status === 'rejected'))
        const filters = [['', 'Semua', st.total], ...GROUPS.filter(k => k !== 'cancelled' || g.cancelled).map(k => [k, GROUP_INFO[k].label, g[k]])]
        return (
          <div className="space-y-4">
            <section aria-label="Ringkasan laporan" className="flex rounded-card bg-panel px-4 py-4 text-white sm:px-6">
              {[[st.total, 'laporan dikirim'], [g.working, 'sudah dijadwalkan'], [sumSupport(items), 'dukungan dari warga']].map(([n, label], i) => (
                <div key={label} className={cx('flex-1', i > 0 && 'border-l border-panel-line pl-4')}>
                  <p className={cx('text-[26px] font-extrabold leading-none sm:text-[32px]', i === 2 && 'text-sun')}>{n}</p>
                  <p className="mt-1.5 text-xs text-panel-muted sm:text-[13px]">{label}</p>
                </div>
              ))}
            </section>
            <div className="relative">
              <Search className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" aria-hidden="true" />
              <input type="search" value={q} onChange={e => setQ(e.target.value)} placeholder="Cari judul atau kode laporan" aria-label="Cari judul atau kode laporan" className="min-h-12 w-full rounded-full border border-line bg-surface py-2.5 pl-11 pr-4 text-base text-ink outline-none transition focus:border-brand focus:ring-3 focus:ring-brand/15 lg:text-[15px]" />
            </div>
            <div role="group" aria-label="Saring menurut arti status" className="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0">
              {filters.map(([k, label, n]) => (
                <button key={k || 'all'} type="button" aria-pressed={group === k} onClick={() => setGroup(k)}
                  className={cx('inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-full border px-4 text-sm font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand', group === k ? 'border-ink bg-ink text-canvas' : 'border-line bg-surface text-ink hover:border-brand hover:text-brand')}>
                  {label}<span className="tabular-nums opacity-70">{n}</span>
                </button>
              ))}
            </div>
            {!shown.length
              ? <Empty text={term ? 'Tidak ada laporan yang cocok dengan pencarian ini.' : 'Tidak ada laporan dengan status ini.'} />
              : <ul className="grid gap-3 lg:grid-cols-2">{shown.map(r => <li key={r.id}><MyReportCard report={r} /></li>)}</ul>}
            <Pager meta={meta} onPage={setPage} />
          </div>
        )
      }}</Async>
    </>
  )
}
