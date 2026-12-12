import { Suspense, lazy } from 'react'
import { Navigate, Outlet, Route, Routes } from 'react-router-dom'
import { Loader2 } from 'lucide-react'
import { useApp } from './context/AppContext'
import Layout from './layouts/Layout'
import { HOME } from './constants'

// Pemecahan bundle per halaman/peran agar pengguna hanya mengunduh kode layar yang dibuka.
const lazyNamed = (load, name) => lazy(() => load().then(m => ({ default: m[name] })))
const loadAuth = () => import('./pages/Auth')
const loadUser = () => import('./pages/UserPages')
const loadCommunity = () => import('./pages/Community')
const loadAdmin = () => import('./pages/AdminPages')
const loadGov = () => import('./pages/GovPages')
const loadCalls = () => import('./pages/CallPages')

const Landing = lazy(() => import('./pages/Landing'))
const ReportDetail = lazy(() => import('./pages/ReportDetail'))
const Login = lazyNamed(loadAuth, 'Login')
const Register = lazyNamed(loadAuth, 'Register')
const Forgot = lazyNamed(loadAuth, 'Forgot')
const Reset = lazyNamed(loadAuth, 'Reset')
const ReportForm = lazyNamed(loadUser, 'ReportForm')
const MyReports = lazyNamed(loadUser, 'MyReports')
const Community = lazyNamed(loadCommunity, 'Community')
const CommunityPost = lazyNamed(loadCommunity, 'CommunityPost')
const AdminDashboard = lazyNamed(loadAdmin, 'AdminDashboard')
const AdminReports = lazyNamed(loadAdmin, 'AdminReports')
const AdminHistory = lazyNamed(loadAdmin, 'AdminHistory')
const GovDashboard = lazyNamed(loadGov, 'GovDashboard')
const GovVerified = lazyNamed(loadGov, 'GovVerified')
const Schedules = lazyNamed(loadGov, 'Schedules')
const AuditLog = lazyNamed(loadGov, 'AuditLog')
const CallFeed = lazyNamed(loadCalls, 'CallFeed')
const CallDetail = lazyNamed(loadCalls, 'CallDetail')
const CallActionItems = lazyNamed(loadCalls, 'CallActionItems')

// Penjaga route: wajib login dan sesuai role
const Guard = ({ role }) => {
  const { user } = useApp()
  if (!user) return <Navigate to="/login" replace />
  if (user.role !== role) return <Navigate to={HOME[user.role]} replace />
  return <Layout />
}
// Transkrip panggilan: peran apa pun, asalkan akun ini pemilik (OWNER_EMAIL di backend).
const Loading = () => <div className="flex min-h-screen items-center justify-center bg-canvas" role="status" aria-label="Memuat"><Loader2 className="h-7 w-7 animate-spin text-brand" /></div>
const CallGuard = () => {
  const { user, callOwner } = useApp()
  if (!user) return <Navigate to="/login" replace />
  if (callOwner === null) return <Loading />
  if (!callOwner) return <Navigate to={HOME[user.role]} replace />
  return <Layout />
}
const Public = () => {
  const { user } = useApp()
  return user ? <Navigate to={HOME[user.role]} replace /> : <Outlet />
}

export default function App() {
  const { user, ready } = useApp()
  // Tunggu pengecekan sesi selesai supaya pengguna yang masih login tidak sempat dilempar ke /login.
  if (!ready) return <Loading />
  return (
    <Suspense fallback={<Loading />}>
      <Routes>
        <Route element={<Public />}>
          <Route path="/" element={<Landing />} />
          <Route path="/login" element={<Login />} />
          <Route path="/register" element={<Register />} />
          <Route path="/forgot-password" element={<Forgot />} />
        </Route>
        {/* Tautan dari email reset password; tetap bisa dibuka walau sedang login di perangkat ini. */}
        <Route path="/reset-password" element={<Reset />} />

        <Route path="/user" element={<Guard role="user" />}>
          <Route index element={<Navigate to="community" replace />} />
          {/* Halaman Ringkasan dihapus; kartu statusnya pindah ke atas Komunitas. Tautan lama tetap mendarat di sana. */}
          <Route path="dashboard" element={<Navigate to="/user/community" replace />} />
          <Route path="reports" element={<MyReports />} />
          <Route path="reports/create" element={<ReportForm />} />
          <Route path="reports/:id" element={<ReportDetail />} />
          <Route path="reports/:id/edit" element={<ReportForm />} />
          <Route path="community" element={<Community />} />
          <Route path="community/:id" element={<CommunityPost />} />
        </Route>

        <Route path="/admin" element={<Guard role="admin" />}>
          <Route index element={<Navigate to="dashboard" replace />} />
          <Route path="dashboard" element={<AdminDashboard />} />
          <Route path="reports" element={<AdminReports />} />
          <Route path="reports/:id" element={<ReportDetail />} />
          <Route path="history" element={<AdminHistory />} />
        </Route>

        <Route path="/government" element={<Guard role="government" />}>
          <Route index element={<Navigate to="dashboard" replace />} />
          <Route path="dashboard" element={<GovDashboard />} />
          <Route path="verified-reports" element={<GovVerified />} />
          <Route path="reports/:id" element={<ReportDetail />} />
          <Route path="schedules" element={<Schedules />} />
          <Route path="audit-log" element={<AuditLog />} />
        </Route>

        <Route path="/calls" element={<CallGuard />}>
          <Route index element={<CallFeed />} />
          <Route path="action-items" element={<CallActionItems />} />
          <Route path=":id" element={<CallDetail />} />
        </Route>

        <Route path="*" element={<Navigate to={user ? HOME[user.role] : '/'} replace />} />
      </Routes>
    </Suspense>
  )
}
