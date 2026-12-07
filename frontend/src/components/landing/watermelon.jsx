import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link } from 'react-router-dom'
import { AnimatePresence, motion, MotionConfig } from 'motion/react'
import { ChevronDown } from 'lucide-react'

// Komponen di berkas ini diadaptasi dari Watermelon UI (ui.watermelon.sh): Scroll Island,
// Card Split Accordian, dan Shimmer Button. Diubah ke JSX, warna memakai token hijau aplikasi,
// dan react-use-measure diganti hook kecil di bawah supaya tidak menambah dependensi lain.

/** Mengukur tinggi elemen agar tinggi kartu bisa dianimasikan. */
function useHeight() {
  const ref = useRef(null)
  const [height, setHeight] = useState(0)
  useLayoutEffect(() => {
    const el = ref.current
    if (!el) return
    const ro = new ResizeObserver(([entry]) => setHeight(entry.target.offsetHeight))
    ro.observe(el)
    setHeight(el.offsetHeight)
    return () => ro.disconnect()
  }, [])
  return [ref, height]
}

/**
 * Scroll Island: pulau mengambang di bawah layar yang menunjukkan seberapa jauh halaman sudah dibaca
 * dan membuka daftar bagian untuk lompat. Versi asli memantau kontainer; di sini memantau jendela.
 */
export function ScrollIsland({ topics }) {
  const [open, setOpen] = useState(false)
  const [progress, setProgress] = useState(0)
  const [visible, setVisible] = useState(false)
  const [mounted, setMounted] = useState(false)
  const [ref, height] = useHeight()
  const toggleRef = useRef(null)

  useEffect(() => {
    setMounted(true)
    const onScroll = () => {
      const max = document.documentElement.scrollHeight - window.innerHeight
      const y = window.scrollY
      setProgress(max > 0 ? Math.min(100, Math.max(0, (y / max) * 100)) : 0)
      setVisible(y > window.innerHeight * 0.6)
    }
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    window.addEventListener('resize', onScroll)
    return () => { window.removeEventListener('scroll', onScroll); window.removeEventListener('resize', onScroll) }
  }, [])

  useEffect(() => {
    if (!open) return
    const onKey = e => { if (e.key === 'Escape') { setOpen(false); toggleRef.current?.focus() } }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open])

  useEffect(() => { if (!visible) setOpen(false) }, [visible])

  const go = id => {
    setOpen(false)
    const el = document.getElementById(id)
    if (!el) return
    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches
    el.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' })
    el.focus({ preventScroll: true })
  }

  if (!mounted) return null
  return createPortal(
    <MotionConfig transition={{ type: 'spring', bounce: 0.2, duration: 0.6 }} reducedMotion="user">
      <AnimatePresence>
        {open && <motion.div key="veil" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} className="fixed inset-0 z-40 bg-ink/30" onClick={() => setOpen(false)} aria-hidden="true" />}
      </AnimatePresence>
      <AnimatePresence>
        {visible && (
          <motion.nav key="island" aria-label="Bagian halaman" initial={{ y: 24, opacity: 0 }} animate={{ y: 0, opacity: 1 }} exit={{ y: 24, opacity: 0 }} className="pointer-events-none fixed inset-x-0 bottom-4 z-50 flex justify-center px-4 sm:bottom-6">
            <motion.div className="pointer-events-auto flex flex-col overflow-hidden bg-panel text-white shadow-pop ring-1 ring-brand-2/40" initial={false} animate={{ height: height || 'auto', width: open ? 'min(360px, calc(100vw - 32px))' : 248, borderRadius: open ? 24 : 32 }}>
              <div ref={ref} className="flex w-full flex-col-reverse">
                <button ref={toggleRef} type="button" onClick={() => setOpen(o => !o)} aria-expanded={open} className="group flex min-h-13 w-full items-center justify-between gap-4 px-3.5 py-2 text-left outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-2">
                  <span className="flex items-center gap-2.5">
                    <span className="relative h-7 w-7 shrink-0 rounded-full" style={{ background: `conic-gradient(var(--color-brand-2) ${progress}%, var(--color-panel-line) 0)` }} aria-hidden="true"><span className="absolute inset-[3px] rounded-full bg-panel" /></span>
                    <span className="whitespace-nowrap text-[15px] font-semibold">Isi halaman</span>
                    <motion.span animate={{ rotate: open ? 0 : 180 }} className="text-panel-muted group-hover:text-white" aria-hidden="true"><ChevronDown size={18} /></motion.span>
                  </span>
                  <span className="rounded-full bg-white/10 px-2.5 py-0.5 text-sm font-bold tabular-nums" aria-label={`${Math.round(progress)} persen dibaca`}>{Math.round(progress)}%</span>
                </button>
                <AnimatePresence mode="popLayout">
                  {open && (
                    <motion.ul key="list" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} className="w-full px-2 pt-2">
                      {topics.map(t => (
                        <li key={t.id}><button type="button" onClick={() => go(t.id)} className="flex min-h-11 w-full items-center rounded-ctl px-3 text-left text-sm text-panel-muted transition hover:bg-white/5 hover:text-white focus-visible:bg-white/10 focus-visible:text-white focus-visible:outline-none">{t.title}</button></li>
                      ))}
                      <li className="mx-3 my-1 h-px bg-panel-line" aria-hidden="true" />
                    </motion.ul>
                  )}
                </AnimatePresence>
              </div>
            </motion.div>
          </motion.nav>
        )}
      </AnimatePresence>
    </MotionConfig>,
    document.body,
  )
}

const spring = { type: 'spring', stiffness: 600, damping: 50, mass: 1 }

function SplitItem({ item, index, total, openIndex, onToggle }) {
  const [ref, height] = useHeight()
  const isOpen = index === openIndex
  const first = index === 0
  const last = index === total - 1
  const beforeOpen = index === openIndex - 1
  const afterOpen = index === openIndex + 1
  const alone = (afterOpen && last) || (beforeOpen && first)
  const R = 24
  let r = [0, 0, 0, 0] // kiri-atas, kanan-atas, kanan-bawah, kiri-bawah
  if (isOpen || alone) { r = [R, R, R, R] } else if (beforeOpen) { r = [0, 0, R, R] } else if (afterOpen) { r = [R, R, 0, 0] } else if (first) { r = [R, R, 0, 0] } else if (last) { r = [0, 0, R, R] }
  const panelId = `split-${item.id}`
  const Icon = item.icon
  return (
    <motion.li layout transition={spring}>
      <motion.div
        transition={spring}
        animate={{ borderTopLeftRadius: r[0], borderTopRightRadius: r[1], borderBottomRightRadius: r[2], borderBottomLeftRadius: r[3], marginBlock: isOpen ? 10 : 0 }}
        className={`overflow-hidden border-x border-line ${isOpen ? 'bg-white' : 'bg-subtle'}`}
        style={{ borderTopWidth: first || afterOpen || isOpen ? 1 : 0, borderBottomWidth: last || beforeOpen || isOpen ? 1 : 0, borderStyle: 'solid', borderColor: 'var(--color-line)' }}
      >
        <button type="button" onClick={() => onToggle(isOpen ? null : item.id)} aria-expanded={isOpen} aria-controls={panelId} className="flex min-h-15 w-full items-center justify-between gap-3 px-4 py-3 text-left outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand sm:px-5">
          <span className="flex items-center gap-3">
            <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-ctl transition-colors ${isOpen ? 'bg-brand text-white' : 'bg-brand-50 text-brand'}`} aria-hidden="true"><Icon size={19} /></span>
            <span><span className="block text-[16px] font-bold text-ink sm:text-lg">{item.title}</span><span className="block text-[13px] text-muted">{item.kicker}</span></span>
          </span>
          <motion.span transition={spring} animate={{ rotate: isOpen ? 180 : 0 }} className="text-muted" aria-hidden="true"><ChevronDown size={22} /></motion.span>
        </button>
        <motion.div id={panelId} role="region" aria-label={item.title} initial={false} transition={spring} animate={{ height: isOpen ? height : 0, opacity: isOpen ? 1 : 0 }} className="overflow-hidden" inert={!isOpen ? '' : undefined}>
          <div ref={ref}>{item.content}</div>
        </motion.div>
      </motion.div>
    </motion.li>
  )
}

/** Card Split Accordian: kartu yang terbuka memisahkan diri dari tumpukan, tetangganya ikut membulat. */
export function SplitAccordion({ items, defaultOpen = null }) {
  const [openId, setOpenId] = useState(defaultOpen)
  const openIndex = items.findIndex(i => i.id === openId)
  return (
    <MotionConfig reducedMotion="user">
      <ul className="w-full">{items.map((item, i) => <SplitItem key={item.id} item={item} index={i} total={items.length} openIndex={openIndex} onToggle={setOpenId} />)}</ul>
    </MotionConfig>
  )
}

/** Shimmer Button sebagai tautan: kilau melintas saat hover atau fokus, mengarahkan mata ke aksi utama. */
export function ShimmerLink({ to, children, className = '' }) {
  return (
    <Link to={to} className={`group relative inline-flex min-h-12 items-center justify-center gap-2 overflow-hidden rounded-full px-6 py-3 text-[15px] font-semibold transition-[background-color,box-shadow] duration-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 ${className}`}>
      <span className="relative z-10 inline-flex items-center gap-2">{children}</span>
      <span aria-hidden="true" className="absolute inset-0 -translate-x-full bg-linear-to-r from-transparent via-white/30 to-transparent transition-transform duration-700 group-hover:translate-x-full group-focus-visible:translate-x-full motion-reduce:hidden" />
    </Link>
  )
}
