import { Fragment, useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { LayoutDashboard, FilePlus, FileText, Users, Inbox, BadgeCheck, CalendarClock, ScrollText, LogOut, X, ChevronRight, ArrowLeft, History, PhoneCall, ListChecks, Moon, Sun, Plus } from 'lucide-react'
import { useApp } from '../context/AppContext'
import { getAdminQueue } from '../services'
import { cx, BrandMark } from '../components/ui'
import NotificationBell from '../components/NotificationBell'
import { HOME, ROLE_LABEL } from '../constants'

const NAV = {
  // Warga mendarat di Komunitas: feed laporan warga yang bisa didukung. Ringkasan pribadi dipindah ke urutan terakhir.
  user: [['/user/community', 'Komunitas', Users], ['/user/reports/create', 'Buat laporan', FilePlus], ['/user/reports', 'Laporan saya', FileText], ['/user/dashboard', 'Ringkasan', LayoutDashboard]],
  admin: [['/admin/dashboard', 'Dashboard', LayoutDashboard], ['/admin/reports', 'Laporan masuk', Inbox], ['/admin/history', 'Riwayat keputusan', History]],
  government: [['/government/dashboard', 'Dashboard', LayoutDashboard], ['/government/verified-reports', 'Laporan terverifikasi', BadgeCheck], ['/government/schedules', 'Penjadwalan', CalendarClock], ['/government/audit-log', 'Audit log', ScrollText]],
}
// Hanya muncul untuk pemilik dashboard transkrip panggilan.
const CALL_NAV = [['/calls', 'Transkrip panggilan', PhoneCall], ['/calls/action-items', 'Tugas panggilan', ListChecks]]
// Tab bawah di layar mobile, dengan label pendek. Menu lain (dan menu tambahan seperti transkrip
// panggilan) yang tidak ada di sini otomatis tampil di lembar akun yang dibuka dari avatar.
// Warga: tombol Lapor bulat di tengah (aksi utama), lalu tab Akun yang membuka lembar akun.
const TAB = {
  user: { '/user/community': 'Komunitas', '/user/reports': 'Laporan', '/user/reports/create': 'Lapor', '/user/dashboard': 'Ringkasan' },
  admin: { '/admin/dashboard': 'Dashboard', '/admin/reports': 'Masuk', '/admin/history': 'Riwayat' },
  government: { '/government/dashboard': 'Dashboard', '/government/verified-reports': 'Terverifikasi', '/government/schedules': 'Jadwal' },
}
const initials = n => (n || '').split(' ').map(x => x[0]).slice(0, 2).join('').toUpperCase()
const Avatar = ({ name, cls = 'h-9 w-9' }) => <div className={cx('flex shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand', cls)}>{initials(name)}</div>
// Menu yang cocok dengan path: sama persis, atau awalan terpanjang (detail /user/reports/5 masuk ke Laporan saya).
// Mode terang jadi bawaan (redesign Desember 2026); mode gelap tetap bisa dipilih dan pilihannya disimpan.
// Kunci lama 'benahi-theme' terisi "dark" otomatis untuk semua orang (bawaan sebelumnya), jadi kuncinya
// diganti supaya semua pengguna mulai dari mode terang. Halaman depan dan login selalu terang.
const THEME_KEY = 'benahi-tema'
const FAB = '/user/reports/create'
function useTheme() {
  const [theme, setTheme] = useState(() => localStorage.getItem(THEME_KEY) || 'light')
  useEffect(() => {
    const root = document.documentElement
    root.classList.toggle('dark', theme === 'dark')
    localStorage.setItem(THEME_KEY, theme)
    return () => root.classList.remove('dark')
  }, [theme])
  return [theme, () => setTheme(t => (t === 'dark' ? 'light' : 'dark'))]
}
function ThemeToggle({ theme, onToggle }) {
  const dark = theme === 'dark'
  return <button type="button" onClick={onToggle} aria-label={dark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'} title={dark ? 'Mode terang' : 'Mode gelap'} className="flex h-11 w-11 items-center justify-center rounded-full border border-line bg-surface text-ink transition hover:bg-subtle focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">{dark ? <Sun size={18} /> : <Moon size={18} />}</button>
}

const match = (list, pathname) => list.filter(([to]) => pathname === to || pathname.startsWith(to + '/')).sort((a, b) => b[0].length - a[0].length)[0]

export default function Layout() {
  const { user, callOwner, signOut } = useApp()
  const [sheet, setSheet] = useState(false)
  const [pending, setPending] = useState(0)
  const [theme, toggleTheme] = useTheme()
  const { pathname } = useLocation()
  const nav = useNavigate()
  const items = callOwner ? [...NAV[user.role], ...CALL_NAV] : NAV[user.role]
  // Urutan tab mengikuti TAB, bukan urutan menu samping, supaya tombol Lapor warga ada di tengah.
  const tabOrder = Object.keys(TAB[user.role] || {})
  const tabs = items.filter(([to]) => TAB[user.role]?.[to]).sort((a, b) => tabOrder.indexOf(a[0]) - tabOrder.indexOf(b[0]))
  const isUser = user.role === 'user'
  const more = items.filter(([to]) => !TAB[user.role]?.[to])

  useEffect(() => {
    setSheet(false)
    if (user.role === 'admin') getAdminQueue({ perPage: 1 }).then(r => setPending(r.meta.total)).catch(() => {})
  }, [pathname, user.role])
  useEffect(() => {
    if (!sheet) return
    const esc = e => e.key === 'Escape' && setSheet(false)
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [sheet])

  // Breadcrumb kontekstual: halaman utama, atau "Menu induk > #id" untuk detail/edit
  const cur = items.find(([to]) => to === pathname)
  const parent = cur ? null : items.filter(([to]) => pathname.startsWith(to + '/')).sort((a, b) => b[0].length - a[0].length)[0]
  const isCall = pathname.startsWith('/calls/')
  const id = pathname.split('/')[isCall ? 2 : 3]
  const detail = isCall ? 'Detail panggilan' : 'Detail laporan'
  const crumb = cur ? [cur[1]] : parent ? [parent[1], pathname.endsWith('/edit') ? `Edit #${id}` : `#${id}`] : [detail]
  const title = cur ? cur[1] : pathname.endsWith('/edit') ? 'Edit laporan' : detail
  const activeTab = match(tabs, pathname)?.[0]
  const badge = to => user.role === 'admin' && to === '/admin/reports' && pending > 0 ? pending : 0
  // Kembali ke halaman sebelumnya; bila halaman dibuka langsung (tanpa riwayat), ke menu induknya.
  const back = () => (window.history.state?.idx > 0 ? nav(-1) : nav(parent?.[0] || HOME[user.role]))
  const out = async () => { await signOut(); nav('/login') }

  return (
    <div className="min-h-screen bg-canvas lg:flex lg:gap-4 lg:p-4">
      <aside className="sticky top-4 hidden h-[calc(100vh-2rem)] w-[252px] shrink-0 flex-col rounded-sheet bg-surface shadow-card lg:flex print:hidden">
        <div className="flex h-20 items-center gap-3 px-6">
          <BrandMark className="h-10 w-10" />
          <p className="text-lg font-bold tracking-tight text-ink">Benahi</p>
        </div>
        <p className="px-6 pt-2 text-xs font-medium text-muted">Menu</p>
        <nav className="flex-1 space-y-1 px-3 py-2" aria-label="Navigasi utama">
          {items.map(([to, label, Icon]) => (
            <NavLink key={to} to={to} end className={({ isActive }) => cx('relative flex min-h-11 items-center gap-3 rounded-2xl px-3 py-2.5 text-[15px] transition', isActive ? 'bg-brand-50 font-bold text-on-brand-50 [&_svg]:text-brand' : 'font-semibold text-muted hover:bg-subtle hover:text-ink')}>
              <Icon size={19} /><span className="flex-1">{label}</span>
              {badge(to) > 0 && <span className="rounded-full bg-panel px-2 py-0.5 text-[11px] font-bold text-white">{badge(to)}</span>}
            </NavLink>
          ))}
        </nav>
        {isUser && (
          <div className="mx-3 mb-1 rounded-card bg-panel p-4">
            <p className="text-[15px] font-bold leading-snug text-white">Melihat fasilitas rusak?</p>
            <p className="mt-1.5 text-[13px] leading-relaxed text-panel-muted">Foto, pilih jenisnya, lalu kirim.</p>
            <Link to={FAB} className="mt-3 flex min-h-11 items-center justify-center gap-2 rounded-full bg-sun text-sm font-extrabold text-ink transition hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"><Plus size={17} strokeWidth={2.6} aria-hidden="true" />Lapor sekarang</Link>
          </div>
        )}
        <div className="m-3 rounded-card bg-subtle p-3">
          <div className="flex items-center gap-3 px-1 py-1"><Avatar name={user.name} /><div className="min-w-0"><p className="truncate text-[13px] font-semibold text-ink">{user.name}</p><p className="text-xs text-muted">{ROLE_LABEL[user.role]}</p></div></div>
          <button onClick={out} className="mt-2 flex w-full items-center gap-2.5 rounded-full px-3 py-2 text-[13px] font-semibold text-muted transition hover:bg-surface hover:text-danger"><LogOut size={16} />Keluar</button>
        </div>
      </aside>

      <div className="min-w-0 flex-1">
        <header className="sticky top-0 z-20 flex h-16 items-center justify-between gap-3 bg-canvas/85 px-4 backdrop-blur sm:px-6 lg:top-4 lg:h-[72px] lg:rounded-sheet lg:bg-surface lg:px-6 lg:shadow-card print:hidden">
          <div className="flex min-w-0 items-center gap-3 lg:hidden">
            {cur
              ? <Link to={HOME[user.role]} aria-label="Ke dashboard" className="flex h-10 w-10 shrink-0 items-center justify-center rounded-ctl focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"><BrandMark className="h-10 w-10" /></Link>
              : <button onClick={back} aria-label="Kembali" className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-line bg-surface text-ink"><ArrowLeft size={18} /></button>}
            <p className="truncate text-[17px] font-semibold text-ink">{title}</p>
          </div>
          <nav aria-label="Breadcrumb" className="hidden min-w-0 items-center gap-1.5 text-sm lg:flex">
            {crumb.map((c, i) => <Fragment key={c}>{i > 0 && <ChevronRight size={14} className="shrink-0 text-muted" />}<span className={cx('truncate', i === crumb.length - 1 ? 'font-semibold text-ink' : 'text-muted')}>{c}</span></Fragment>)}
          </nav>
          <div className="flex shrink-0 items-center gap-2 sm:gap-3">
            <ThemeToggle theme={theme} onToggle={toggleTheme} />
            <NotificationBell />
            {!isUser && <button onClick={() => setSheet(true)} aria-label="Akun dan menu lainnya" aria-haspopup="dialog" className="rounded-full lg:hidden"><Avatar name={user.name} cls="h-11 w-11" /></button>}
            <div className="hidden items-center gap-3 lg:flex"><Avatar name={user.name} cls="h-10 w-10" /><div className="leading-tight"><p className="text-sm font-semibold text-ink">{user.name}</p><p className="text-xs text-muted">{user.email || ROLE_LABEL[user.role]}</p></div></div>
          </div>
        </header>
        <main className="mx-auto w-full max-w-[1200px] p-4 pb-28 sm:p-6 sm:pb-28 lg:px-2 lg:pb-8 lg:pt-7"><Outlet /></main>
      </div>

      <nav aria-label="Navigasi utama" className="fixed inset-x-0 bottom-0 z-30 rounded-t-sheet bg-surface pb-[env(safe-area-inset-bottom)] shadow-[0_-8px_24px_rgb(18_26_22/.06)] lg:hidden print:hidden">
        <ul className="grid" style={{ gridTemplateColumns: `repeat(${tabs.length + (isUser ? 1 : 0)}, minmax(0, 1fr))` }}>
          {tabs.map(([to, , Icon]) => {
            const on = to === activeTab
            if (isUser && to === FAB) return (
              <li key={to} className="flex justify-center">
                <Link to={to} aria-current={on ? 'page' : undefined} className="-mt-8 flex flex-col items-center gap-1 text-xs font-extrabold text-ink focus:outline-none [&:focus-visible>span]:ring-2 [&:focus-visible>span]:ring-brand">
                  <span className="flex h-[60px] w-[60px] items-center justify-center rounded-full border-[5px] border-canvas bg-brand text-white shadow-[0_8px_18px_rgb(27_122_70/.35)]"><Plus size={26} strokeWidth={2.6} aria-hidden="true" /></span>
                  {TAB.user[to]}
                </Link>
              </li>
            )
            return (
              <li key={to}>
                <Link to={to} aria-current={on ? 'page' : undefined} className={cx('relative flex h-14 flex-col items-center justify-center gap-1 text-xs transition', on ? 'font-extrabold text-brand' : 'font-semibold text-muted hover:text-ink')}>
                  <span className="relative"><Icon size={21} strokeWidth={on ? 2.4 : 2} />
                    {badge(to) > 0 && <span className="absolute -right-2.5 -top-1.5 min-w-4 rounded-full bg-rose-500 px-1 text-center text-[10px] font-bold leading-4 text-white">{badge(to)}</span>}
                  </span>
                  {TAB[user.role][to]}
                </Link>
              </li>
            )
          })}
          {isUser && (
            <li>
              <button type="button" onClick={() => setSheet(true)} aria-haspopup="dialog" className="flex h-14 w-full flex-col items-center justify-center gap-1 text-xs font-semibold text-muted transition hover:text-ink">
                <Avatar name={user.name} cls="h-6 w-6" />Akun
              </button>
            </li>
          )}
        </ul>
      </nav>

      {sheet && (
        <div className="anim-fade fixed inset-0 z-50 flex items-end bg-black/55 lg:hidden" onClick={() => setSheet(false)}>
          <div role="dialog" aria-modal="true" aria-label="Akun" className="anim-sheet w-full rounded-t-sheet bg-surface p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-pop" onClick={e => e.stopPropagation()}>
            <div className="mb-3 flex items-center gap-3 px-1">
              <Avatar name={user.name} cls="h-11 w-11" />
              <div className="min-w-0 flex-1"><p className="truncate text-[15px] font-semibold text-ink">{user.name}</p><p className="text-[13px] text-muted">{user.email ? `${ROLE_LABEL[user.role]} · ${user.email}` : ROLE_LABEL[user.role]}</p></div>
              <button onClick={() => setSheet(false)} aria-label="Tutup" className="flex h-11 w-11 items-center justify-center rounded-ctl text-muted hover:bg-canvas"><X size={18} /></button>
            </div>
            {more.length > 0 && <ul className="border-t border-line py-2">{more.map(([to, label, Icon]) => (
              <li key={to}><NavLink to={to} end className={({ isActive }) => cx('flex min-h-12 items-center gap-3 rounded-ctl px-3 text-sm font-semibold', isActive ? 'bg-brand-50 text-brand' : 'text-ink hover:bg-canvas')}><Icon size={18} />{label}</NavLink></li>
            ))}</ul>}
            <div className="border-t border-line pt-2">
              <button onClick={out} className="flex min-h-12 w-full items-center gap-3 rounded-ctl px-3 text-sm font-semibold text-danger hover:bg-rose-50"><LogOut size={18} />Keluar</button>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}
