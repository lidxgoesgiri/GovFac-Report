import { Navigate, Outlet, Route, Routes } from 'react-router-dom'
import { Loader2 } from 'lucide-react'
import { useApp } from './context/AppContext'
import Layout from './layouts/Layout'
import { Login, Register, Forgot, Reset } from './pages/Auth'
import { UserDashboard, ReportForm, MyReports } from './pages/UserPages'
import { Community, CommunityPost } from './pages/Community'
import ReportDetail from './pages/ReportDetail'
import { AdminDashboard, AdminReports, AdminHistory } from './pages/AdminPages'
import { GovDashboard, GovVerified, Schedules, AuditLog } from './pages/GovPages'
import { CallFeed, CallDetail, CallActionItems } from './pages/CallPages'
import Landing from './pages/Landing'
import { HOME } from './constants'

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
        <Route path="dashboard" element={<UserDashboard />} />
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
  )
}
