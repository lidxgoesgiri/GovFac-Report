import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { AnimatePresence, motion, MotionConfig, useScroll, useSpring, useTransform } from 'motion/react'
import { Construction, Check, Users, ClipboardCheck, Landmark, Pause, Play, Route } from 'lucide-react'
import { STATUS_ICON } from '../components/ui'
import { ScrollIsland, SplitAccordion, ShimmerLink } from '../components/landing/watermelon'
import { PIPELINE, STATUS_LABEL, STATUS_STYLE, STEP_INFO, REASON_LABEL, REPORT_LIMITS, ROLE_LABEL } from '../constants'

// Halaman depan untuk pengunjung yang belum masuk. Semua tahap dan label diambil dari constants.js
// supaya halaman ini selalu sama dengan alur status di backend. Tidak ada angka atau testimoni:
// layanan belum punya data publik yang bisa dikutip.

const DETAIL = {
  ai_validation: { actor: 'Sistem', text: 'Foto dan isi laporan diperiksa otomatis lebih dulu. Hasilnya menentukan apakah laporan masuk antrean Admin.' },
  admin_review: { actor: 'Admin', text: `Admin membaca laporan beserta fotonya. Laporan yang tidak layak ditolak dengan alasan tercatat, misalnya ${REASON_LABEL.duplicate} atau ${REASON_LABEL.unclear_evidence}.` },
  approved: { actor: 'Admin', text: 'Laporan dinyatakan layak ditangani dan siap dikirim ke instansi pemerintah.' },
  forwarded: { actor: 'Admin ke Pemerintah', text: 'Laporan berpindah ke Pemerintah bersama seluruh riwayatnya, jadi tidak ada yang perlu dijelaskan ulang.' },
  gov_approved: { actor: 'Pemerintah', text: 'Pemerintah menyetujui penanganan dengan tanda tangan digital yang tersimpan di laporan.' },
  scheduled: { actor: 'Pemerintah', text: 'Tanggal pekerjaan perbaikan ditetapkan dan tampil di halaman laporan Anda.' },
}

const SECTIONS = [
  { id: 'masalah', title: 'Masalahnya' },
  { id: 'tentang', title: 'Siapa kami' },
  { id: 'solusi', title: 'Mengapa kami' },
  { id: 'alur', title: 'Alur pelaporan' },
  { id: 'peran', title: 'Siapa melakukan apa' },
  { id: 'mulai', title: 'Mulai melapor' },
]

const Wordmark = ({ light }) => (
  <Link to="/" className={`flex min-h-11 items-center gap-2.5 rounded-ctl focus:outline-none focus-visible:ring-2 focus-visible:ring-brand ${light ? 'text-white' : 'text-ink'}`}>
    <span className="flex h-9 w-9 items-center justify-center rounded-ctl bg-brand text-white" aria-hidden="true"><Construction size={18} /></span>
    <span className="whitespace-nowrap text-[15px] font-bold tracking-tight sm:text-[17px]">Lapor Infrastruktur</span>
  </Link>
)

function Header() {
  return (
    <header className="mx-auto flex max-w-6xl items-center justify-between gap-2 px-4 py-3 sm:px-8">
      <Wordmark />
      <nav aria-label="Utama" className="flex shrink-0 items-center gap-0.5 sm:gap-2">
        <a href="#masalah" className="hidden min-h-11 items-center rounded-full px-3 text-sm font-semibold text-muted transition hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand md:inline-flex">Masalahnya</a>
        <a href="#solusi" className="hidden min-h-11 items-center rounded-full px-3 text-sm font-semibold text-muted transition hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand md:inline-flex">Mengapa kami</a>
        <a href="#alur" className="hidden min-h-11 items-center rounded-full px-3 text-sm font-semibold text-muted transition hover:text-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand lg:inline-flex">Alur pelaporan</a>
        <Link to="/login" className="inline-flex min-h-11 items-center rounded-full px-3 text-sm font-semibold text-ink transition hover:text-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">Masuk</Link>
        <Link to="/register" className="inline-flex min-h-11 items-center rounded-full bg-brand px-4 text-sm font-semibold text-white transition hover:bg-brand-hover active:scale-[.98] focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">Daftar</Link>
      </nav>
    </header>
  )
}

// Foto dari Unsplash (lisensi Unsplash, bebas dipakai). Dimuat langsung dari CDN Unsplash dengan ukuran sesuai layar.
const photo = (id, w) => `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&w=${w}&q=70`
const PHOTOS = {
  genangan: { id: '1560782205-4dd83ceb0270', alt: 'Lubang jalan berisi genangan air', by: 'Matt Hoffman', tag: 'Rusak' },
  lubang: { id: '1768056088977-be5e941500e1', alt: 'Lubang di trotoar beton yang retak', by: 'Mikhail Savin', tag: 'Rusak' },
  retak: { id: '1635068741358-ab1b9813623f', alt: 'Aspal jalan retak dan terangkat', by: 'Jens Aber', tag: 'Rusak' },
  kerucut: { id: '1767326387947-76a57780e998', alt: 'Kerucut lalu lintas di atas trotoar yang rusak', by: 'Juan Pablo', tag: 'Rusak' },
  rambu: { id: '1670962760739-c018027f745c', alt: 'Rambu pekerjaan jalan di tepi jalan kota', by: 'Wizarto Pro', tag: 'Diperbaiki' },
  alatBerat: { id: '1503708928676-1cb796a0891e', alt: 'Ekskavator mengerjakan perbaikan jalan', by: 'Jamar Penny', tag: 'Diperbaiki' },
  marka: { id: '1640459665989-20669a3b6446', alt: 'Petugas mengecat marka jalan baru', by: 'Tolu Olarewaju', tag: 'Diperbaiki' },
  trotoar: { id: '1634979642325-8d7a87f3d6a4', alt: 'Trotoar Jakarta yang rapi dan teduh', by: 'Denissa Devy', tag: 'Terawat' },
  lampu: { id: '1566276423184-a8c13d2a88a1', alt: 'Jalan yang terang oleh lampu jalan di malam hari', by: 'Fawazlul Rizqi', tag: 'Terawat' },
  bangku: { id: '1688604584577-fdf30b8252b3', alt: 'Bangku taman di tepi jalan', by: 'Ari Nuraya', tag: 'Terawat' },
  jembatan: { id: '1747055282667-9d1f4f1f20dd', alt: 'Jembatan di tepi danau dengan pagar terawat', by: 'Deski Jayantoro', tag: 'Terawat' },
  taman: { id: '1579923272605-85def6c777a3', alt: 'Lapangan dan pepohonan di taman kota', by: 'Tusik Only', tag: 'Terawat' },
}
const P = PHOTOS
// Tiap kolom mencampur yang rusak, yang sedang diperbaiki, dan yang terawat: itulah cerita layanan ini.
const MOSAIC = [
  [P.genangan, P.trotoar, P.rambu, P.bangku],
  [P.alatBerat, P.lampu, P.lubang, P.jembatan],
  [P.retak, P.taman, P.marka, P.kerucut],
]
const TAG_STYLE = { Rusak: 'bg-white text-danger', Diperbaiki: 'bg-[#FEF3C7] text-[#92400E]', Terawat: 'bg-brand-50 text-on-brand-50' }

function Photo({ p, w = 600, className = '', priority = false, ratio = '4 / 5', alt }) {
  return <img src={photo(p.id, w)} srcSet={`${photo(p.id, Math.round(w / 2))} ${Math.round(w / 2)}w, ${photo(p.id, w)} ${w}w`} sizes={`${Math.round(w / 2)}px`} alt={alt ?? p.alt} title={`Foto: ${p.by} / Unsplash`} width={400} height={500} style={{ aspectRatio: ratio }} loading={priority ? 'eager' : 'lazy'} fetchpriority={priority ? 'high' : 'auto'} decoding="async" className={`block w-full bg-line object-cover ${className}`} />
}

/**
 * Mosaik foto miring yang bergulir pelan, diadaptasi dari hero Daytake. Kolom bergantian arah supaya terasa hidup,
 * berhenti saat disorot kursor, punya tombol jeda (gerak lebih dari 5 detik), dan diam bila pengguna meminta gerak dikurangi.
 */
function PhotoMosaic() {
  const [paused, setPaused] = useState(false)
  return (
    <div className="relative h-[420px] overflow-hidden sm:h-[520px] lg:absolute lg:inset-y-0 lg:right-0 lg:h-auto lg:w-[50%]">
      <div className="mosaic-mask absolute inset-0">
        <div className="absolute -inset-x-[12%] -inset-y-[20%] flex gap-3 sm:gap-4 [transform:rotate(-9deg)]">
          {MOSAIC.map((col, ci) => (
            <div key={ci} className={`mosaic-col flex-1 ${ci % 2 ? 'mosaic-down' : 'mosaic-up'} ${ci === 1 ? 'mt-16' : ''}`} style={{ animationDuration: `${48 + ci * 10}s`, animationPlayState: paused ? 'paused' : undefined }}>
              {[...col, ...col].map((p, i) => (
                <figure key={i} aria-hidden={i >= col.length || undefined} className="relative mb-3 overflow-hidden rounded-card ring-1 ring-black/5 sm:mb-4">
                  <Photo p={p} w={480} priority={i < 2 && ci < 2} alt={i >= col.length ? '' : undefined} />
                  <figcaption className={`absolute left-3 top-3 rounded-full px-2.5 py-1 text-xs font-bold shadow-card ${TAG_STYLE[p.tag]}`}>{p.tag}</figcaption>
                </figure>
              ))}
            </div>
          ))}
        </div>
      </div>
      <button type="button" onClick={() => setPaused(v => !v)} aria-pressed={paused} className="absolute bottom-4 right-4 z-10 inline-flex min-h-11 items-center gap-2 rounded-full bg-white/95 px-4 text-[13px] font-semibold text-ink shadow-card ring-1 ring-line transition hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-brand motion-reduce:hidden">
        {paused ? <Play size={14} aria-hidden="true" /> : <Pause size={14} aria-hidden="true" />}{paused ? 'Putar foto' : 'Jeda foto'}
      </button>
    </div>
  )
}

const HEAD_1 = 'Fasilitas umum rusak?'
const HEAD_2 = 'Laporkan, lalu pantau.'

function Hero() {
  let k = 0
  const animWords = (text, cls) => text.split(' ').map((w, i, arr) => (
    <motion.span key={k++} className={`inline-block whitespace-pre ${cls}`} initial={{ opacity: 0, y: '0.35em' }} animate={{ opacity: 1, y: 0 }} transition={{ delay: 0.05 * k, duration: 0.5, ease: [0.2, 0.8, 0.2, 1] }}>{w}{i < arr.length - 1 ? ' ' : ''}</motion.span>
  ))
  return (
    <section aria-labelledby="hero-title" className="relative overflow-hidden bg-white lg:min-h-[640px]">
      <div className="mx-auto max-w-6xl px-5 pb-10 pt-10 sm:px-8 sm:pt-14 lg:py-24">
        <div className="lg:max-w-[46%]">
          <h1 id="hero-title" className="text-[40px] font-bold leading-[1.05] tracking-tight text-ink sm:text-6xl lg:text-[64px]">
            <span className="block">{animWords(HEAD_1, '')}</span>
            <span className="block">{animWords(HEAD_2, 'text-brand')}</span>
          </h1>
          <p className="mt-6 max-w-md text-[15px] leading-7 text-muted sm:text-base">Kirim foto jalan, trotoar, jembatan, atau lampu jalan yang rusak. Sistem memeriksa laporan Anda, Admin meninjaunya, lalu Pemerintah menyetujui dan menjadwalkan perbaikannya.</p>
          <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
            <ShimmerLink to="/register" className="bg-brand text-white hover:bg-brand-hover focus-visible:ring-brand">Buat akun dan kirim laporan</ShimmerLink>
            <Link to="/login" className="inline-flex min-h-12 items-center justify-center rounded-full px-6 text-[15px] font-semibold text-ink ring-1 ring-line transition hover:bg-subtle hover:ring-brand/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">Masuk ke akun</Link>
          </div>
          <a href="#alur" className="mt-10 flex max-w-md items-center gap-3 rounded-ctl py-1 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand" aria-hidden="true"><Route size={18} /></span>
            <span><span className="block text-xs text-muted">Perjalanan setiap laporan</span><span className="block text-sm font-bold text-ink">{STATUS_LABEL[PIPELINE[0]]} sampai {STATUS_LABEL[PIPELINE[PIPELINE.length - 1]]}, {PIPELINE.length} tahap</span></span>
          </a>
        </div>
      </div>
      <PhotoMosaic />
    </section>
  )
}

// Empat masalah ini menjadi tulang punggung halaman: bagian Solusi menjawabnya satu per satu dengan nomor yang sama.
const PROBLEMS = [
  { n: '01', photo: 'genangan', title: 'Keluhan tersebar, tidak pernah jadi laporan.', text: 'Foto jalan berlubang beredar di grup WhatsApp dan media sosial, lalu tenggelam. Tidak ada catatan yang bisa ditindaklanjuti petugas.' },
  { n: '02', photo: 'lubang', title: 'Pelapor tidak tahu kelanjutannya.', text: 'Setelah melapor, warga tidak mendapat kabar apakah laporannya dibaca, ditolak, atau sudah masuk jadwal perbaikan.' },
  { n: '03', photo: 'retak', title: 'Antrean penuh laporan ganda.', text: 'Kerusakan yang sama dilaporkan berkali-kali dan bercampur dengan laporan yang bukan fasilitas umum. Petugas habis waktu untuk memilah.' },
  { n: '04', photo: 'kerucut', title: 'Sulit menelusuri siapa yang memutuskan.', text: 'Saat perbaikan tertunda, tidak jelas di tahap mana laporan berhenti dan siapa yang sedang memegangnya.' },
]

/** Masalah: dua kolom berselang tinggi, foto kerusakan nyata mengulang irama mosaik di hero. */
function Problem() {
  return (
    <section id="masalah" tabIndex={-1} aria-labelledby="masalah-title" className="scroll-mt-4 bg-canvas py-20 outline-none sm:py-28">
      <div className="mx-auto max-w-6xl px-5 sm:px-8">
        <div className="grid gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:items-end">
          <h2 id="masalah-title" className="text-[30px] font-bold leading-[1.1] tracking-tight text-ink sm:text-5xl">Kerusakannya terlihat semua orang. Laporannya yang sering hilang.</h2>
          <p className="text-[15px] leading-7 text-muted sm:text-base">Jalan berlubang, trotoar amblas, atau lampu jalan mati biasanya sudah dikeluhkan banyak warga. Masalahnya ada pada apa yang terjadi setelah keluhan itu disampaikan.</p>
        </div>
        <ol className="mt-12 grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:mt-16">
          {PROBLEMS.map((p, i) => (
            <motion.li key={p.n} initial={{ opacity: 0, y: 24 }} whileInView={{ opacity: 1, y: 0 }} viewport={{ once: true, margin: '-80px' }} transition={{ duration: 0.5, ease: [0.2, 0.8, 0.2, 1] }} className={i % 2 ? 'sm:mt-20' : ''}>
              <div className="relative overflow-hidden rounded-card">
                <Photo p={PHOTOS[p.photo]} w={900} ratio={i % 2 ? '4 / 3' : '16 / 10'} />
                <span className="absolute left-4 top-4 rounded-full bg-white px-3 py-1 text-sm font-bold tabular-nums text-danger">{p.n}</span>
              </div>
              <h3 className="mt-5 text-xl font-bold tracking-tight text-ink sm:text-2xl">{p.title}</h3>
              <p className="mt-2 max-w-md text-[15px] leading-7 text-muted">{p.text}</p>
            </motion.li>
          ))}
        </ol>
      </div>
    </section>
  )
}

const ABOUT = 'Lapor Infrastruktur adalah tempat warga melaporkan kerusakan fasilitas umum dan mengikuti penanganannya sampai selesai. Admin memeriksa setiap laporan, Pemerintah menyetujui dan menjadwalkan perbaikan, dan semua langkah itu tercatat dalam satu riwayat yang bisa dibaca pelapor.'

function RevealWord({ word, progress, range }) {
  const opacity = useTransform(progress, range, [0.18, 1])
  return <motion.span style={{ opacity }} className="motion-reduce:!opacity-100">{word} </motion.span>
}

/** Siapa kami: paragraf besar yang menebal kata demi kata saat digulir, supaya pembaca membacanya utuh. */
function About() {
  const ref = useRef(null)
  const { scrollYProgress } = useScroll({ target: ref, offset: ['start 80%', 'end 45%'] })
  const words = ABOUT.split(' ')
  return (
    <section id="tentang" tabIndex={-1} aria-labelledby="tentang-title" className="scroll-mt-4 bg-white py-20 outline-none sm:py-28">
      <div className="mx-auto max-w-6xl px-5 sm:px-8">
        <h2 id="tentang-title" className="text-sm font-bold text-brand">Siapa kami</h2>
        <p ref={ref} className="mt-5 max-w-5xl text-[26px] font-bold leading-[1.3] tracking-tight text-ink sm:text-4xl lg:text-[44px]">
          <span className="sr-only">{ABOUT}</span>
          <span aria-hidden="true">{words.map((w, i) => <RevealWord key={i} word={w} progress={scrollYProgress} range={[i / words.length, (i + 1) / words.length]} />)}</span>
        </p>
        <div className="mt-14 grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
          {[PHOTOS.trotoar, PHOTOS.jembatan, PHOTOS.lampu, PHOTOS.bangku].map((p, i) => (
            <figure key={p.id} className={`overflow-hidden rounded-card ${i % 2 ? 'sm:translate-y-8' : ''}`}><Photo p={p} w={600} ratio="3 / 4" /></figure>
          ))}
        </div>
        <p className="mt-6 text-sm text-muted sm:mt-14">Yang ingin kami jaga bersama warga: trotoar, jembatan, lampu jalan, dan ruang publik yang aman dipakai setiap hari.</p>
      </div>
    </section>
  )
}

const ANSWERS = [
  { n: '01', problem: 'Keluhan tersebar', title: 'Satu tempat untuk melapor.', text: `Setiap laporan dikirim lewat formulir yang sama: judul, deskripsi, lokasi, dan sampai ${REPORT_LIMITS.photos} foto. Laporan lalu punya halamannya sendiri.`, where: 'Menu Buat Laporan' },
  { n: '02', problem: 'Tidak ada kabar', title: 'Status yang bisa dipantau kapan saja.', text: `Halaman laporan menampilkan ${PIPELINE.length} tahap penanganan beserta riwayatnya, dan Anda mendapat notifikasi setiap kali status berubah.`, where: 'Laporan Saya dan notifikasi' },
  { n: '03', problem: 'Laporan ganda', title: 'Diperiksa sebelum masuk antrean.', text: `Validasi AI memeriksa laporan lebih dulu, lalu Admin meninjaunya. Laporan yang sama ditolak dengan alasan ${REASON_LABEL.duplicate}, jadi antrean berisi kerusakan yang perlu ditangani.`, where: 'Validasi AI dan tinjauan Admin' },
  { n: '04', problem: 'Tidak bisa ditelusuri', title: 'Setiap keputusan tercatat.', text: 'Pemerintah menyetujui penanganan dengan tanda tangan digital, dan setiap tindakan petugas masuk ke log audit.', where: 'Tanda tangan digital dan log audit' },
]

/** Mengapa kami: tiap baris memasangkan masalah bernomor dengan jawabannya di aplikasi. */
function WhyUs() {
  return (
    <section id="solusi" tabIndex={-1} aria-labelledby="solusi-title" className="scroll-mt-4 bg-canvas px-3 pt-16 outline-none sm:px-5 sm:pt-20">
      <div className="mx-auto max-w-6xl rounded-sheet bg-panel px-6 py-14 text-white sm:px-10 sm:py-20 lg:px-14">
        <div className="max-w-3xl">
          <p className="text-sm font-bold text-brand-2">Mengapa Lapor Infrastruktur</p>
          <h2 id="solusi-title" className="mt-3 text-[28px] font-bold leading-tight tracking-tight sm:text-4xl">Empat masalah tadi, dan cara kami menanganinya.</h2>
        </div>
        <ol className="mt-10 border-t border-panel-line sm:mt-14">
          {ANSWERS.map(a => (
            <motion.li key={a.n} initial={{ opacity: 0 }} whileInView={{ opacity: 1 }} viewport={{ once: true, margin: '-60px' }} transition={{ duration: 0.5 }} className="grid gap-3 border-b border-panel-line py-7 transition-colors hover:bg-white/[.03] sm:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] sm:gap-8 sm:py-9">
              <p className="flex items-baseline gap-3 text-panel-muted"><span className="text-sm font-bold tabular-nums text-brand-2">{a.n}</span><span className="text-[15px] line-through decoration-panel-muted/60">{a.problem}</span></p>
              <div>
                <h3 className="text-xl font-bold tracking-tight sm:text-2xl">{a.title}</h3>
                <p className="mt-2 max-w-xl text-[15px] leading-7 text-panel-muted">{a.text}</p>
                <p className="mt-3 inline-flex rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-white">{a.where}</p>
              </div>
            </motion.li>
          ))}
        </ol>
      </div>
    </section>
  )
}

function StatusChip({ status }) {
  const Icon = STATUS_ICON[status]
  return <span className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[13px] font-semibold ${STATUS_STYLE[status]}`}><Icon size={14} aria-hidden="true" />{STATUS_LABEL[status]}</span>
}

/** Kartu contoh yang menempel di layar lebar dan berganti tahap mengikuti gulir, diadaptasi dari ide panggung lengket. */
function TicketCard({ active }) {
  const status = PIPELINE[active]
  return (
    <div className="rounded-card bg-white p-6 shadow-pop ring-1 ring-line">
      <div className="flex items-center justify-between gap-3">
        <span className="rounded-full bg-subtle px-2.5 py-1 text-xs font-semibold text-muted ring-1 ring-line">Contoh laporan</span>
        <span className="text-xs font-semibold tabular-nums text-muted">Tahap {active + 1} dari {PIPELINE.length}</span>
      </div>
      <div className="relative mt-4 overflow-hidden rounded-ctl"><Photo p={P.genangan} w={720} ratio="16 / 9" /><span className="absolute bottom-2 left-2 rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-semibold text-ink">Foto dari pelapor</span></div>
      <p className="mt-4 text-lg font-bold tracking-tight text-ink">Lubang di badan jalan dekat halte</p>
      <div className="mt-3 h-8">
        <AnimatePresence mode="wait" initial={false}>
          <motion.div key={status} initial={{ opacity: 0, y: 6 }} animate={{ opacity: 1, y: 0 }} exit={{ opacity: 0, y: -6 }} transition={{ duration: 0.2 }}><StatusChip status={status} /></motion.div>
        </AnimatePresence>
      </div>
      <ol className="mt-5 space-y-1" aria-label="Riwayat tahap contoh">
        {PIPELINE.map((s, i) => (
          <li key={s} className={`flex items-center gap-3 rounded-ctl px-2 py-1.5 text-sm transition-colors duration-300 ${i === active ? 'bg-brand-50 font-semibold text-on-brand-50' : i < active ? 'text-ink' : 'text-muted'}`}>
            <span className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full transition-colors duration-300 ${i <= active ? 'bg-brand text-white' : 'ring-1 ring-line'}`} aria-hidden="true">{i < active && <Check size={12} strokeWidth={3} />}</span>
            {STATUS_LABEL[s]}
          </li>
        ))}
      </ol>
    </div>
  )
}

function Flow() {
  const listRef = useRef(null)
  const stepRefs = useRef([])
  const [active, setActive] = useState(0)
  const { scrollYProgress } = useScroll({ target: listRef, offset: ['start 60%', 'end 60%'] })
  const line = useSpring(scrollYProgress, { stiffness: 120, damping: 24, mass: 0.4 })

  useEffect(() => {
    const io = new IntersectionObserver(entries => {
      entries.forEach(e => { if (e.isIntersecting) { setActive(Number(e.target.dataset.index)) } })
    }, { rootMargin: '-45% 0px -45% 0px' })
    stepRefs.current.forEach(el => el && io.observe(el))
    return () => io.disconnect()
  }, [])

  return (
    <section id="alur" tabIndex={-1} aria-labelledby="alur-title" className="mx-auto max-w-6xl scroll-mt-4 px-5 pb-10 pt-20 outline-none sm:px-8 sm:pt-28">
      <div className="max-w-2xl">
        <h2 id="alur-title" className="text-[28px] font-bold leading-tight tracking-tight text-ink sm:text-4xl">Cara kerjanya: enam tahap, satu riwayat.</h2>
        <p className="mt-4 text-[15px] leading-7 text-muted sm:text-base">Begini perjalanan satu laporan setelah Anda kirim. Status hanya bisa berpindah lewat satu jalur di sistem, jadi tidak ada tahap yang terlewat diam-diam.</p>
      </div>
      <div className="mt-12 grid gap-10 lg:mt-16 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] lg:gap-16">
        <div className="hidden lg:block"><div className="sticky top-[18vh]"><TicketCard active={active} /></div></div>
        <ol ref={listRef} className="relative">
          <span className="absolute bottom-6 left-[19px] top-6 w-0.5 rounded-full bg-line" aria-hidden="true" />
          <motion.span style={{ scaleY: line }} className="absolute bottom-6 left-[19px] top-6 w-0.5 origin-top rounded-full bg-brand motion-reduce:hidden" aria-hidden="true" />
          {PIPELINE.map((s, i) => {
            const Icon = STATUS_ICON[s]
            const on = i <= active
            return (
              <li key={s} ref={el => { stepRefs.current[i] = el }} data-index={i} className="relative flex gap-5 pb-14 last:pb-0 lg:min-h-[46vh] lg:pb-0">
                <span className={`relative z-10 flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition-colors duration-300 ${on ? 'bg-brand text-white' : 'bg-white text-muted ring-1 ring-line'}`} aria-hidden="true"><Icon size={18} /></span>
                <div className="min-w-0 pt-1.5">
                  <p className="text-[13px] font-semibold text-muted">Tahap {i + 1} &middot; {DETAIL[s].actor}</p>
                  <h3 className={`mt-1 text-2xl font-bold tracking-tight transition-colors duration-300 sm:text-[28px] ${i === active ? 'text-ink' : 'text-ink/55'}`}>{STATUS_LABEL[s]}</h3>
                  <p className="mt-2 text-[15px] font-semibold text-ink">{STEP_INFO[s]}.</p>
                  <p className="mt-1.5 max-w-md text-[15px] leading-7 text-muted">{DETAIL[s].text}</p>
                  <div className="mt-4 lg:hidden"><StatusChip status={s} /></div>
                </div>
              </li>
            )
          })}
        </ol>
      </div>
    </section>
  )
}

const Bullets = ({ items, photo }) => (
  <div>
  {photo && <div className="px-4 pt-1 sm:pl-[72px] sm:pr-5"><div className="overflow-hidden rounded-ctl"><Photo p={photo} w={720} ratio="16 / 7" /></div></div>}
  <ul className="space-y-2.5 px-5 pb-5 pt-1 sm:pl-[72px]">
    {items.map(t => <li key={t} className="flex gap-2.5 text-[15px] leading-6 text-ink"><Check size={17} className="mt-0.5 shrink-0 text-brand" aria-hidden="true" />{t}</li>)}
  </ul>
  </div>
)

const ROLES = [
  { id: 'user', icon: Users, title: ROLE_LABEL.user, kicker: 'Pelapor', content: <Bullets items={[`Kirim laporan dengan judul, deskripsi, lokasi, dan sampai ${REPORT_LIMITS.photos} foto.`, 'Pantau tahap setiap laporan di menu Laporan Saya, lengkap dengan riwayatnya.', 'Dapat notifikasi saat status laporan berubah.', 'Lihat dan dukung laporan publik warga lain di menu Komunitas.']} photo={P.lubang} /> },
  { id: 'admin', icon: ClipboardCheck, title: ROLE_LABEL.admin, kicker: 'Peninjau', content: <Bullets items={['Meninjau laporan yang sudah lolos pemeriksaan otomatis.', 'Menyetujui, menolak dengan alasan, atau meneruskan laporan ke Pemerintah.', 'Semua keputusan tersimpan di menu Riwayat.']} photo={P.rambu} /> },
  { id: 'government', icon: Landmark, title: ROLE_LABEL.government, kicker: 'Penindak lanjut', content: <Bullets items={['Menerima laporan yang sudah diverifikasi Admin.', 'Menyetujui penanganan dengan tanda tangan digital.', 'Menetapkan jadwal pekerjaan perbaikan.', 'Setiap tindakan tercatat di log audit.']} photo={P.marka} /> },
]

function Roles() {
  return (
    <section id="peran" tabIndex={-1} aria-labelledby="peran-title" className="scroll-mt-4 bg-white py-20 outline-none sm:py-28">
      <div className="mx-auto grid max-w-6xl gap-10 px-5 sm:px-8 lg:grid-cols-[minmax(0,6fr)_minmax(0,5fr)] lg:gap-16">
        <div className="lg:order-2 lg:pt-4">
          <h2 id="peran-title" className="text-[28px] font-bold leading-tight tracking-tight text-ink sm:text-4xl">Tiga peran, masing-masing dengan tugas yang jelas.</h2>
          <p className="mt-4 text-[15px] leading-7 text-muted sm:text-base">Warga melapor, Admin memilah, Pemerintah menindaklanjuti. Setiap akun hanya melihat menu yang sesuai dengan perannya.</p>
          <div className="mt-8 rounded-card bg-canvas p-5">
            <p className="text-sm font-bold text-ink">Bila laporan ditolak</p>
            <p className="mt-1.5 text-sm leading-6 text-muted">Alasannya ikut tercatat dan bisa Anda baca di laporan: {Object.values(REASON_LABEL).join(', ').toLowerCase()}.</p>
          </div>
        </div>
        <div className="lg:order-1"><SplitAccordion items={ROLES} defaultOpen="user" /></div>
      </div>
    </section>
  )
}

function Closing() {
  return (
    <section id="mulai" tabIndex={-1} aria-labelledby="mulai-title" className="scroll-mt-4 px-3 py-16 outline-none sm:px-5 sm:py-20">
      <div className="relative mx-auto flex max-w-6xl flex-col gap-8 overflow-hidden rounded-sheet bg-panel px-6 py-12 text-white sm:px-10 lg:flex-row lg:items-end lg:justify-between lg:px-14 lg:py-20">
        <Photo p={P.lampu} w={1400} ratio="auto" alt="" className="absolute inset-0 h-full" />
        <span className="absolute inset-0 bg-linear-to-r from-panel/95 via-panel/75 to-panel/35" aria-hidden="true" />
        <div className="relative max-w-2xl">
          <h2 id="mulai-title" className="text-[28px] font-bold leading-tight tracking-tight sm:text-4xl">Kerusakan yang tidak dilaporkan tidak masuk antrean siapa pun.</h2>
          <p className="mt-4 text-[15px] leading-7 text-white/85 sm:text-base">Buat akun warga dengan email, lalu kirim laporan pertama Anda dari ponsel atau komputer.</p>
        </div>
        <div className="relative flex flex-col gap-3 sm:flex-row lg:flex-col lg:items-stretch">
          <ShimmerLink to="/register" className="bg-white text-brand hover:bg-brand-50 focus-visible:ring-white focus-visible:ring-offset-panel">Buat akun warga</ShimmerLink>
          <Link to="/login" className="inline-flex min-h-12 items-center justify-center rounded-full px-6 text-[15px] font-semibold text-white ring-1 ring-white/40 transition hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Sudah punya akun? Masuk</Link>
        </div>
      </div>
    </section>
  )
}

const FOOT_LINK = 'inline-flex min-h-11 items-center text-[15px] text-panel-muted transition hover:text-white focus:outline-none focus-visible:text-white focus-visible:underline'

/** Footer gelap: tautan hanya ke bagian dan halaman yang benar-benar ada, motif enam tahap diulang, nama layanan dibuat besar sebagai penutup. */
function Footer() {
  return (
    <footer className="overflow-hidden rounded-t-sheet bg-panel text-white">
      <div className="mx-auto max-w-6xl px-5 pt-14 sm:px-8 sm:pt-16">
        <div className="grid gap-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
          <div>
            <Wordmark light />
            <p className="mt-4 max-w-sm text-[15px] leading-7 text-panel-muted">Layanan pelaporan kerusakan infrastruktur publik. Warga melapor, Admin meninjau, Pemerintah menjadwalkan perbaikan.</p>
            <Link to="/register" className="mt-6 inline-flex min-h-11 items-center rounded-full bg-brand-2 px-5 text-sm font-semibold text-panel transition hover:bg-[#93D0AD] focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-2 focus-visible:ring-offset-2 focus-visible:ring-offset-panel">Buat akun warga</Link>
          </div>
          <div className="grid grid-cols-2 gap-8 sm:grid-cols-[1fr_1fr_1.4fr]">
            <nav aria-label="Bagian halaman (footer)">
              <p className="text-[13px] font-semibold text-white">Di halaman ini</p>
              <ul className="mt-2">{SECTIONS.map(s => <li key={s.id}><a href={`#${s.id}`} className={FOOT_LINK}>{s.title}</a></li>)}</ul>
            </nav>
            <nav aria-label="Akun">
              <p className="text-[13px] font-semibold text-white">Akun</p>
              <ul className="mt-2">
                <li><Link to="/login" className={FOOT_LINK}>Masuk</Link></li>
                <li><Link to="/register" className={FOOT_LINK}>Daftar</Link></li>
                <li><Link to="/forgot-password" className={FOOT_LINK}>Lupa kata sandi</Link></li>
              </ul>
            </nav>
            <div className="col-span-2 sm:col-span-1">
              <p className="text-[13px] font-semibold text-white">Tahap setiap laporan</p>
              <ol className="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1.5 text-[13px]">
                {PIPELINE.map((s, i) => <li key={s} className={`flex items-center gap-2 ${i === PIPELINE.length - 1 ? 'font-semibold text-brand-2' : 'text-panel-muted'}`}>{STATUS_LABEL[s]}{i < PIPELINE.length - 1 && <span className="h-1 w-1 rounded-full bg-panel-line" aria-hidden="true" />}</li>)}
              </ol>
            </div>
          </div>
        </div>
        <div className="mt-12 flex flex-col gap-1 border-t border-panel-line py-5 text-[13px] text-panel-muted sm:flex-row sm:items-center sm:justify-between">
          <p>Lapor Infrastruktur, pelayanan publik digital.</p>
          <p>Foto oleh fotografer di <a href="https://unsplash.com/license" target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center font-semibold text-white underline-offset-4 hover:underline focus:outline-none focus-visible:underline">Unsplash</a></p>
        </div>
      </div>
      <p aria-hidden="true" className="-mb-[0.22em] select-none whitespace-nowrap px-4 text-center text-[min(8.6vw,7.5rem)] font-bold leading-none tracking-tighter text-panel-line">Lapor Infrastruktur</p>
      <div className="h-20 sm:h-24" aria-hidden="true" />
    </footer>
  )
}

export default function Landing() {
  useEffect(() => { document.title = 'Lapor Infrastruktur | Laporkan kerusakan fasilitas umum' }, [])
  return (
    <MotionConfig reducedMotion="user">
      <div className="min-h-screen overflow-x-clip bg-canvas">
        <div className="bg-white"><Header /></div>
        <main>
          <Hero />
          <Problem />
          <About />
          <WhyUs />
          <Flow />
          <Roles />
          <Closing />
        </main>
        <Footer />
        <ScrollIsland topics={SECTIONS} />
      </div>
    </MotionConfig>
  )
}
